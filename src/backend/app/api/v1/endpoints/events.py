import json
import time
from datetime import datetime

import numpy as np
from fastapi import APIRouter, Depends, HTTPException, Request, status
from sqlalchemy import insert, select
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.database import get_db
from app.core.security import assert_session_claims, get_current_session
from app.models.analytics_models import AttentionScore, Evento, Sesion
from app.schemas.event_schemas import BatchEventPayload, BatchResponse
from app.services.feature_extractor import FeatureExtractor
from app.services.neuro_engine import NeurocognitiveEngine

router = APIRouter()

MAX_EVENTS_PER_BATCH = 2000


@router.post("/batch", response_model=BatchResponse, summary="Ingesta masiva de microinteracciones en lote (5s)")
async def ingest_batch_events(
    payload: BatchEventPayload,
    request: Request,
    current_session: dict = Depends(get_current_session),
    db: AsyncSession = Depends(get_db),
):
    """
    Ingesta asíncrona de telemetría de estudiante:
    1. Valida que el lote pertenezca a la sesión y al usuario autenticados.
    2. Inserción masiva de microinteracciones en PostgreSQL (Bulk Insert).
    3. Extracción de vector de características matemáticas 5D.
    4. Clasificación probabilística en RAM (<30ms) mediante attention_model.pkl.
    5. Evaluación de la regla de intervención activa (Active Recall).
    """
    t_start = time.perf_counter()

    # 1. Autorización: el token debe ser de esta sesión, usuario, actividad y curso.
    assert_session_claims(
        current_session,
        session_id=payload.session_id,
        user_id=payload.user_id,
        activity_id=payload.activity_id,
        course_id=payload.course_id,
    )

    session = await db.get(Sesion, payload.session_id)
    if not session:
        raise HTTPException(
            status_code=status.HTTP_404_NOT_FOUND,
            detail="Sesión de analítica no encontrada.",
        )

    if (
        session.moodle_user_id != payload.user_id
        or session.moodle_activity_id != payload.activity_id
        or session.moodle_course_id != payload.course_id
    ):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="La sesión no pertenece al usuario, actividad o curso indicados.",
        )

    if session.estado != "activa":
        if payload.is_final_batch and session.estado == "completada":
            # Idempotencia al reintentar el cierre de una sesión ya completada.
            return BatchResponse(
                session_id=payload.session_id,
                attention_level="Media",
                attention_score=0.55,
                probabilities={"Alta": 0.0, "Media": 1.0, "Baja": 0.0},
                intervention_triggered=False,
                intervention_id=None,
                quiz_payload=None,
                inference_time_ms=0.0,
                message="La sesión ya se encontraba finalizada.",
            )
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail="La sesión ya fue finalizada y no acepta más telemetría.",
        )

    if len(payload.events) > MAX_EVENTS_PER_BATCH:
        raise HTTPException(
            status_code=status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
            detail=f"El lote excede el máximo de {MAX_EVENTS_PER_BATCH} eventos.",
        )

    # Registrar el tiempo real de lectura acumulado que reporta el tracker.
    # El máximo evita que un lote atrasado reduzca el tiempo ya contabilizado;
    # el tope con el reloj de pared impide que un cliente infle el valor para
    # saltarse el tiempo mínimo de lectura.
    wall_elapsed = max(
        0.0,
        (datetime.utcnow() - session.fecha_inicio).total_seconds(),
    )
    reported_active = float(payload.tiempo_permanencia_sec or 0.0)
    session.tiempo_activo_seg = max(
        float(session.tiempo_activo_seg or 0.0),
        min(reported_active, wall_elapsed + 5.0),
    )

    # 2. Inserción masiva optimizada (Bulk insert) en la tabla 'eventos'.
    if payload.events:
        event_dicts = [
            {
                "sesion_id": payload.session_id,
                "tipo": e.tipo,
                "fecha": datetime.utcfromtimestamp(e.timestamp / 1000.0)
                if e.timestamp > 10000000000
                else datetime.utcnow(),
                "metadatos_json": json.dumps(e.metadatos) if e.metadatos else None,
            }
            for e in payload.events
        ]
        await db.execute(insert(Evento).values(event_dicts))

    # 3. Extracción de vector de características 5D.
    features_df = FeatureExtractor.extract_features(
        events=payload.events,
        window_duration_sec=payload.window_duration_sec,
        tiempo_permanencia_seccion=payload.tiempo_permanencia_sec,
    )

    # 4. Inferencia de Machine Learning en RAM.
    model = getattr(request.app.state, "model", None)
    if model is not None:
        probabilities_raw = model.predict_proba(features_df)[0]
        classes = list(model.classes_)
        prob_dict = {str(c): float(p) for c, p in zip(classes, probabilities_raw)}
        best_idx = int(np.argmax(probabilities_raw))
        attention_level = str(classes[best_idx])
    else:
        # Heurística de respaldo si el modelo estuviera ausente.
        prob_dict = {"Alta": 0.33, "Media": 0.34, "Baja": 0.33}
        attention_level = "Media"

    # 5. Cálculo del score continuo de atención.
    attention_score = NeurocognitiveEngine.calculate_attention_score(
        prediction=attention_level,
        probabilities=prob_dict,
    )

    t_inference = (time.perf_counter() - t_start) * 1000.0

    # 6. Persistencia del AttentionScore:
    # - Se omite si el modal estaba abierto para no penalizar al estudiante mientras responde.
    # - En el lote final (is_final_batch=True) sin eventos nuevos, no insertar un score
    #   artificial de inactividad si la sesión ya tiene registros previos.
    should_persist_score = not payload.modal_open
    if payload.is_final_batch and not payload.events:
        existing_score = (
            await db.execute(
                select(AttentionScore.id)
                .where(AttentionScore.sesion_id == payload.session_id)
                .limit(1)
            )
        ).scalar_one_or_none()
        if existing_score is not None:
            should_persist_score = False
        else:
            # Si fue el único lote de la sesión y no hubo eventos, evitar castigar con 0%.
            attention_level = "Media"
            attention_score = 0.70

    if should_persist_score:
        score_record = AttentionScore(
            sesion_id=payload.session_id,
            score=attention_score,
            nivel=attention_level,
            latencia_ms=round(t_inference, 2),
            fecha=datetime.utcnow(),
        )
        db.add(score_record)
        await db.flush()

    # 7. Evaluación de activación de Active Recall (nunca disparar al finalizar sesión).
    if payload.is_final_batch:
        trigger, intervention_id, quiz_payload, reason = (
            False,
            None,
            None,
            "Lote final de cierre procesado correctamente.",
        )
    else:
        trigger, intervention_id, quiz_payload, reason = await NeurocognitiveEngine.evaluate_intervention_trigger(
            session_id=payload.session_id,
            attention_level=attention_level,
            attention_score=attention_score,
            db=db,
            attention_threshold=payload.attention_threshold,
            elapsed_sec=payload.tiempo_permanencia_sec,
            min_reading_time_sec=payload.min_reading_time_sec,
            activity_id=payload.activity_id,
            site_id=payload.site_id,
            quiz_source_mode=payload.quiz_source_mode,
            cooldown_seconds=payload.cooldown_seconds,
            max_interventions=payload.max_interventions,
            allow_repeat_questions=payload.allow_repeat_questions,
            hysteresis_windows=payload.hysteresis_windows,
            modal_open=payload.modal_open,
        )

    await db.commit()

    return BatchResponse(
        session_id=payload.session_id,
        attention_level=attention_level,
        attention_score=attention_score,
        probabilities=prob_dict,
        intervention_triggered=trigger,
        intervention_id=intervention_id,
        quiz_payload=quiz_payload,
        inference_time_ms=round(t_inference, 2),
        message=reason,
    )
