from typing import Any, Dict, List

from fastapi import APIRouter, Depends, HTTPException, status
from sqlalchemy import func, select
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.database import get_db
from app.core.security import authorize_analytics
from app.models.analytics_models import AttentionScore, Intervencion, Sesion
from app.schemas.moodle_schemas import ActivityAnalyticsResponse, TimelinePoint

router = APIRouter()

MAX_TIMELINE_POINTS = 120


@router.get(
    "/activity/{activity_id}",
    response_model=ActivityAnalyticsResponse,
    summary="Métricas agregadas para el Dashboard Docente de Moodle",
)
async def get_activity_analytics(
    activity_id: int,
    auth: Dict[str, Any] = Depends(authorize_analytics),
    db: AsyncSession = Depends(get_db),
):
    """
    Consolida las métricas de la actividad mod_neurolearn para alimentar el gráfico
    y los indicadores del archivo report.php en Moodle.

    El endpoint ya no es público: exige un JWT docente o la firma HMAC
    server-to-server que emite api_client.php desde Moodle.
    """
    if auth.get("auth_type") == "hmac" and int(auth.get("activity_id", -1)) != int(activity_id):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="La firma HMAC no corresponde a la actividad solicitada.",
        )

    if auth.get("auth_type") == "jwt" and auth.get("activity_id") is not None:
        if int(auth["activity_id"]) != int(activity_id):
            raise HTTPException(
                status_code=status.HTTP_403_FORBIDDEN,
                detail="El token docente no corresponde a la actividad solicitada.",
            )

    # 1. Sesiones de la actividad.
    session_stmt = select(Sesion.id, Sesion.moodle_user_id).where(
        Sesion.moodle_activity_id == activity_id
    )
    session_res = await db.execute(session_stmt)
    sessions = session_res.all()
    session_ids = [row[0] for row in sessions]
    user_ids = {row[1] for row in sessions}

    total_students = len(user_ids)

    if not session_ids:
        return ActivityAnalyticsResponse(
            activity_id=activity_id,
            total_students=0,
            average_attention=0.0,
            interventions_count=0,
            timeline=[],
        )

    # 2. Promedio y serie temporal de atención (sin límite artificial de 50).
    scores_stmt = (
        select(AttentionScore)
        .where(AttentionScore.sesion_id.in_(session_ids))
        .order_by(AttentionScore.fecha.asc())
    )
    scores_res = await db.execute(scores_stmt)
    scores = list(scores_res.scalars().all())

    avg_score = 0.0
    timeline: List[TimelinePoint] = []
    if scores:
        avg_score = round(
            float(sum(item.score for item in scores) / len(scores)) * 100.0, 1
        )

        # Downsampling uniforme solo para la visualización, conservando
        # etiquetas de tiempo reales en lugar de "0s, 5s, 10s..." ficticias.
        step = max(1, len(scores) // MAX_TIMELINE_POINTS)
        sampled = scores[::step]
        if sampled[-1].id != scores[-1].id:
            sampled.append(scores[-1])

        for item in sampled:
            timeline.append(
                TimelinePoint(
                    timestamp=item.fecha.strftime("%H:%M:%S"),
                    score=round(float(item.score), 3),
                    level=item.nivel,
                )
            )

    # 3. Total de intervenciones.
    interv_stmt = select(func.count(Intervencion.id)).where(
        Intervencion.sesion_id.in_(session_ids)
    )
    interv_res = await db.execute(interv_stmt)
    interventions_count = int(interv_res.scalar() or 0)

    return ActivityAnalyticsResponse(
        activity_id=activity_id,
        total_students=total_students,
        average_attention=avg_score,
        interventions_count=interventions_count,
        timeline=timeline,
    )
