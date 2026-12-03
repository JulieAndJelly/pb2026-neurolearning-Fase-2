import json
from datetime import datetime
from typing import Any, Dict

from fastapi import APIRouter, Depends, HTTPException, status
from sqlalchemy import and_, func, select
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.database import get_db
from app.core.security import authorize_quizzes_status, authorize_quizzes_sync
from app.models.analytics_models import Quiz
from app.schemas.quiz_schemas import (
    QuizStatusResponse,
    QuizSyncRequest,
    QuizSyncResponse,
)

router = APIRouter()


@router.put(
    "/{activity_id}/quizzes/sync",
    response_model=QuizSyncResponse,
    summary="Sincronización HMAC de quizzes personalizados por actividad (Opción B)",
)
async def sync_activity_quizzes(
    activity_id: int,
    payload: QuizSyncRequest,
    auth: Dict[str, Any] = Depends(authorize_quizzes_sync),
    db: AsyncSession = Depends(get_db),
):
    """
    Recibe desde Moodle (fuente de verdad) el banco plano completo de preguntas
    de una actividad (Tema X) y lo sincroniza atómicamente en `neurolearn_db`:
    - Upsert por (site_id, moodle_activity_id, moodle_question_id).
    - Soft-delete (`activo=False`) para preguntas eliminadas en Moodle,
      preservando la integridad referencial histórica de `intervenciones`.
    """
    if int(auth["activity_id"]) != int(activity_id) or int(auth["course_id"]) != int(payload.course_id):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="La firma HMAC no corresponde a la actividad o curso indicados.",
        )

    site_id = (payload.site_id or auth.get("site_id") or "default").strip() or "default"
    if site_id != auth.get("site_id", "default"):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="El site_id del cuerpo no coincide con la cabecera firmada.",
        )

    existing_stmt = select(Quiz).where(
        and_(
            Quiz.site_id == site_id,
            Quiz.moodle_activity_id == activity_id,
        )
    )
    existing_res = await db.execute(existing_stmt)
    existing_list = existing_res.scalars().all()
    existing_by_qid = {
        q.moodle_question_id: q
        for q in existing_list
        if q.moodle_question_id is not None
    }

    now = datetime.utcnow()
    incoming_qids = set()
    synced_count = 0

    for item in payload.questions:
        incoming_qids.add(item.moodle_question_id)
        correct_answer = item.opciones[item.correct_index]
        opciones_json = json.dumps(item.opciones, ensure_ascii=False)

        record = existing_by_qid.get(item.moodle_question_id)
        if record:
            record.pregunta = item.pregunta
            record.opciones_json = opciones_json
            record.correct_index = item.correct_index
            record.respuesta_correcta = correct_answer
            record.dificultad = item.dificultad
            record.tema = item.tema
            record.explicacion = item.explicacion
            record.activo = bool(item.activo)
            record.updated_at = now
        else:
            record = Quiz(
                site_id=site_id,
                moodle_activity_id=activity_id,
                moodle_question_id=item.moodle_question_id,
                pregunta=item.pregunta,
                opciones_json=opciones_json,
                correct_index=item.correct_index,
                respuesta_correcta=correct_answer,
                dificultad=item.dificultad,
                tema=item.tema,
                explicacion=item.explicacion,
                activo=bool(item.activo),
                updated_at=now,
            )
            db.add(record)
        synced_count += 1

    # Soft-delete para preguntas removidas en Moodle (preserva historial de intervenciones).
    deactivated_count = 0
    for existing_q in existing_list:
        if existing_q.moodle_question_id not in incoming_qids and existing_q.activo:
            existing_q.activo = False
            existing_q.updated_at = now
            deactivated_count += 1

    await db.commit()

    active_stmt = select(func.count(Quiz.id)).where(
        and_(
            Quiz.site_id == site_id,
            Quiz.moodle_activity_id == activity_id,
            Quiz.activo.is_(True),
        )
    )
    active_total = int((await db.execute(active_stmt)).scalar() or 0)

    return QuizSyncResponse(
        status="success",
        site_id=site_id,
        activity_id=activity_id,
        synced_count=synced_count,
        deactivated_count=deactivated_count,
        active_total=active_total,
    )


@router.get(
    "/{activity_id}/quizzes/status",
    response_model=QuizStatusResponse,
    summary="Estado de sincronización del banco de quizzes de una actividad",
)
async def get_activity_quizzes_status(
    activity_id: int,
    auth: Dict[str, Any] = Depends(authorize_quizzes_status),
    db: AsyncSession = Depends(get_db),
):
    """Permite a Moodle verificar cuántas preguntas activas tiene sincronizadas FastAPI."""
    if int(auth["activity_id"]) != int(activity_id):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="La firma HMAC no corresponde a la actividad solicitada.",
        )

    site_id = auth.get("site_id", "default")

    active_count = int(
        (
            await db.execute(
                select(func.count(Quiz.id)).where(
                    and_(
                        Quiz.site_id == site_id,
                        Quiz.moodle_activity_id == activity_id,
                        Quiz.activo.is_(True),
                    )
                )
            )
        ).scalar()
        or 0
    )

    inactive_count = int(
        (
            await db.execute(
                select(func.count(Quiz.id)).where(
                    and_(
                        Quiz.site_id == site_id,
                        Quiz.moodle_activity_id == activity_id,
                        Quiz.activo.is_(False),
                    )
                )
            )
        ).scalar()
        or 0
    )

    global_count = int(
        (
            await db.execute(
                select(func.count(Quiz.id)).where(
                    and_(
                        Quiz.moodle_activity_id.is_(None),
                        Quiz.activo.is_(True),
                    )
                )
            )
        ).scalar()
        or 0
    )

    return QuizStatusResponse(
        site_id=site_id,
        activity_id=activity_id,
        active_custom_count=active_count,
        inactive_custom_count=inactive_count,
        global_fallback_count=global_count,
    )
