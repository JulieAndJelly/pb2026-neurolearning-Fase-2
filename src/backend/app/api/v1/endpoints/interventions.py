from datetime import datetime
import json
from fastapi import APIRouter, Depends, HTTPException, status
from sqlalchemy.ext.asyncio import AsyncSession
from sqlalchemy import select
from app.core.database import get_db
from app.core.security import assert_session_claims, get_current_session
from app.schemas.event_schemas import InterventionResponseRequest, InterventionResponseResult
from app.models.analytics_models import Intervencion, Quiz

router = APIRouter()

@router.post("/respond", response_model=InterventionResponseResult, summary="Validación de microquiz de Active Recall")
async def respond_to_intervention(
    payload: InterventionResponseRequest,
    current_session: dict = Depends(get_current_session),
    db: AsyncSession = Depends(get_db)
):
    """
    Procesa la respuesta emitida por el estudiante en el modal interactivo de Moodle:
    1. Verifica la exactitud cognitiva de la alternativa seleccionada.
    2. Actualiza el estado de la intervención a 'respondida'.
    3. Retorna retroalimentación explicativa para afianzar la consolidación de la memoria.
    """
    stmt = select(Intervencion).where(Intervencion.id == payload.intervention_id)
    res = await db.execute(stmt)
    intervencion = res.scalars().first()

    if not intervencion:
        raise HTTPException(
            status_code=status.HTTP_404_NOT_FOUND,
            detail="Intervención no encontrada en la base de datos de analítica."
        )

    # El estudiante solo puede responder intervenciones de su propia sesión.
    assert_session_claims(current_session, session_id=intervencion.sesion_id)

    q_stmt = select(Quiz).where(Quiz.id == intervencion.quiz_id)
    q_res = await db.execute(q_stmt)
    quiz = q_res.scalars().first()

    if not quiz:
        raise HTTPException(
            status_code=status.HTTP_404_NOT_FOUND,
            detail="Pregunta de microquiz asociada no encontrada."
        )

    # Idempotencia: si ya fue respondida, devolver el resultado almacenado.
    if intervencion.estado == "respondida":
        return InterventionResponseResult(
            status="success",
            es_correcta=bool(intervencion.es_correcta),
            feedback=quiz.explicacion or (
                "¡Excelente razonamiento!" if intervencion.es_correcta
                else f"La alternativa correcta es: '{quiz.respuesta_correcta}'."
            ),
            respuesta_correcta=quiz.respuesta_correcta,
        )

    # Evaluación de la respuesta (soporta comparación por texto normalizado y por correct_index)
    selected_norm = payload.respuesta_seleccionada.strip().lower()
    expected_answer = quiz.respuesta_correcta
    if quiz.correct_index is not None:
        try:
            opciones = json.loads(quiz.opciones_json)
            if 0 <= int(quiz.correct_index) < len(opciones):
                expected_answer = str(opciones[int(quiz.correct_index)])
        except (ValueError, TypeError):
            pass

    es_correcta = (selected_norm == expected_answer.strip().lower())

    intervencion.estado = "respondida"
    intervencion.fecha_respuesta = datetime.utcnow()
    intervencion.respuesta_dada = payload.respuesta_seleccionada
    intervencion.tiempo_respuesta_seg = payload.tiempo_respuesta_seg
    intervencion.es_correcta = es_correcta

    await db.commit()

    feedback = quiz.explicacion if quiz.explicacion else (
        "¡Excelente razonamiento!" if es_correcta else f"La alternativa correcta es: '{expected_answer}'."
    )

    return InterventionResponseResult(
        status="success",
        es_correcta=es_correcta,
        feedback=feedback,
        respuesta_correcta=expected_answer
    )
