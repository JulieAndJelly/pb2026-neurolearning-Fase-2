from fastapi import APIRouter, Depends, HTTPException, status
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.database import get_db
from app.core.security import consume_nonce, verify_finalize_signature
from app.models.analytics_models import Sesion
from app.schemas.moodle_schemas import FinalizeSessionRequest, FinalizeSessionResponse
from app.services.neuro_engine import NeurocognitiveEngine

router = APIRouter()


@router.post(
    "/{session_id}/finalize",
    response_model=FinalizeSessionResponse,
    summary="Finaliza una sesión y calcula la calificación consolidada",
)
async def finalize_session(
    session_id: int,
    payload: FinalizeSessionRequest,
    db: AsyncSession = Depends(get_db),
):
    """
    Cierre server-to-server de una sesión de lectura.

    Moodle (api_client.php) firma la petición con HMAC; el backend:
    1. Verifica firma, ventana temporal y nonce anti-replay.
    2. Comprueba que la sesión pertenece al usuario/actividad/curso.
    3. Valida el tiempo mínimo de lectura.
    4. Calcula atención, retención y nota final desde datos persistidos.
    """
    if not verify_finalize_signature(
        session_id=session_id,
        user_id=payload.user_id,
        activity_id=payload.activity_id,
        course_id=payload.course_id,
        min_reading_time=payload.min_reading_time,
        grade_max=payload.grade_max,
        timestamp=payload.timestamp,
        nonce=payload.nonce,
        signature=payload.signature,
    ):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Firma HMAC de finalización no válida o expirada.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    await consume_nonce(db, payload.nonce, scope="finalize")

    session = await db.get(Sesion, session_id)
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

    summary = await NeurocognitiveEngine.compute_session_summary(
        session_id=session_id,
        db=db,
        min_reading_time_sec=payload.min_reading_time,
        grade_max=payload.grade_max,
    )

    if summary is None:
        raise HTTPException(
            status_code=status.HTTP_404_NOT_FOUND,
            detail="No fue posible consolidar la sesión.",
        )

    return FinalizeSessionResponse(**summary)
