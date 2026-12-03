from datetime import datetime, timedelta
from fastapi import APIRouter, Depends, HTTPException, status
from sqlalchemy.ext.asyncio import AsyncSession
from sqlalchemy import select, and_
from app.core.database import get_db
from app.core.security import consume_nonce, create_access_token, verify_hmac_signature
from app.schemas.moodle_schemas import MoodleAuthRequest, MoodleAuthResponse
from app.models.analytics_models import Sesion

router = APIRouter()

VALID_ROLES = {"student", "teacher", "editingteacher", "manager"}

# Una sesión activa que lleva demasiado tiempo abierta (pestaña abandonada)
# no debe reutilizarse indefinidamente: se cierra y se inicia una nueva.
ACTIVE_SESSION_MAX_AGE = timedelta(hours=4)

@router.post("/token", response_model=MoodleAuthResponse, summary="Handshake criptográfico Moodle SSO")
async def moodle_auth_handshake(
    payload: MoodleAuthRequest,
    db: AsyncSession = Depends(get_db)
):
    """
    Verifica la firma criptográfica HMAC-SHA256 emitida por el plugin PHP de Moodle.
    Si la firma es auténtica y el timestamp es válido, inicializa una sesión de analítica
    y emite un token JWT de autorización con expiración de 2 horas.
    """
    # 1. Validación de la firma HMAC
    is_valid = verify_hmac_signature(
        user_id=payload.user_id,
        activity_id=payload.activity_id,
        course_id=payload.course_id,
        role=payload.role,
        timestamp=payload.timestamp,
        nonce=payload.nonce,
        signature=payload.signature
    )

    if not is_valid:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Firma criptográfica HMAC no válida o expiración temporal excedida (Anti-Replay).",
            headers={"WWW-Authenticate": "HMAC-SHA256"}
        )

    if payload.role not in VALID_ROLES:
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="Rol no permitido para el handshake.",
        )

    # Anti-replay persistente: el mismo nonce no puede usarse dos veces.
    await consume_nonce(db, payload.nonce, scope="auth")

    site_id = (payload.site_id or "default").strip() or "default"

    # 2. Localizar o crear la sesión de analítica en PostgreSQL
    stmt = select(Sesion).where(
        and_(
            Sesion.site_id == site_id,
            Sesion.moodle_user_id == payload.user_id,
            Sesion.moodle_activity_id == payload.activity_id,
            Sesion.moodle_course_id == payload.course_id,
            Sesion.estado == "activa"
        )
    ).order_by(Sesion.id.desc())
    res = await db.execute(stmt)
    sesion = res.scalars().first()

    if sesion and (datetime.utcnow() - sesion.fecha_inicio) > ACTIVE_SESSION_MAX_AGE:
        sesion.estado = "inactiva"
        await db.commit()
        sesion = None

    if not sesion:
        sesion = Sesion(
            site_id=site_id,
            moodle_user_id=payload.user_id,
            moodle_activity_id=payload.activity_id,
            moodle_course_id=payload.course_id,
            role=payload.role,
            estado="activa",
            fecha_inicio=datetime.utcnow()
        )
        db.add(sesion)
        await db.commit()
        await db.refresh(sesion)
    elif sesion.role != payload.role:
        sesion.role = payload.role
        await db.commit()

    # 3. Emisión del JWT efímero
    jwt_data = {
        "sub": str(payload.user_id),
        "session_id": sesion.id,
        "activity_id": payload.activity_id,
        "course_id": payload.course_id,
        "role": payload.role
    }
    access_token = create_access_token(data=jwt_data)

    return MoodleAuthResponse(
        access_token=access_token,
        token_type="bearer",
        session_id=sesion.id,
        expires_in=7200,
        role=payload.role
    )
