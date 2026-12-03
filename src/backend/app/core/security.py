import hashlib
import hmac
import time
from datetime import datetime, timedelta
from typing import Any, Dict, Optional

from fastapi import Depends, Header, HTTPException, Request, status
from jose import JWTError, jwt
from sqlalchemy import delete, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.config import settings
from app.core.database import get_db
from app.models.analytics_models import AuthNonce

TEACHER_ROLES = {"teacher", "editingteacher", "manager"}


def _hmac_secret() -> str:
    if not settings.MOODLE_NEUROLEARN_SECRET_KEY:
        raise HTTPException(
            status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
            detail="MOODLE_NEUROLEARN_SECRET_KEY no está configurada en el backend.",
        )
    return settings.MOODLE_NEUROLEARN_SECRET_KEY


def _jwt_secret() -> str:
    if not settings.JWT_SECRET_KEY:
        raise HTTPException(
            status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
            detail="JWT_SECRET_KEY no está configurada en el backend.",
        )
    return settings.JWT_SECRET_KEY


def _constant_time_compare(expected: str, received: str) -> bool:
    return hmac.compare_digest(expected, received or "")


def verify_hmac_signature(
    user_id: int,
    activity_id: int,
    course_id: int,
    role: str,
    timestamp: int,
    nonce: str,
    signature: str,
) -> bool:
    """
    Valida la firma HMAC-SHA256 del handshake Moodle -> FastAPI.

    El string canónico debe coincidir exactamente con api_client.php:
        user_id:activity_id:course_id:role:timestamp:nonce
    """
    current_time = int(time.time())
    if abs(current_time - int(timestamp)) > settings.HMAC_WINDOW_SECONDS:
        return False

    canonical = f"{user_id}:{activity_id}:{course_id}:{role}:{timestamp}:{nonce}"
    computed = hmac.new(
        _hmac_secret().encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()

    return _constant_time_compare(computed, signature)


def _format_grade(value: float) -> str:
    """Formatea la nota igual que PHP para que la firma HMAC coincida."""
    formatted = ("%.2f" % float(value)).rstrip("0").rstrip(".")
    return formatted or "0"


def verify_finalize_signature(
    session_id: int,
    user_id: int,
    activity_id: int,
    course_id: int,
    min_reading_time: int,
    grade_max: float,
    timestamp: int,
    nonce: str,
    signature: str,
) -> bool:
    """
    Valida la firma HMAC de la finalización server-to-server de una sesión.

    Canónico:
        finalize:session_id:user_id:activity_id:course_id:min_reading_time:grade_max:timestamp:nonce
    """
    current_time = int(time.time())
    if abs(current_time - int(timestamp)) > settings.HMAC_WINDOW_SECONDS:
        return False

    canonical = (
        f"finalize:{session_id}:{user_id}:{activity_id}:{course_id}:"
        f"{int(min_reading_time)}:{_format_grade(grade_max)}:{timestamp}:{nonce}"
    )
    computed = hmac.new(
        _hmac_secret().encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()

    return _constant_time_compare(computed, signature)


def verify_analytics_signature(
    activity_id: int,
    course_id: int,
    timestamp: int,
    nonce: str,
    signature: str,
) -> bool:
    """
    Valida la firma HMAC del dashboard docente.

    Canónico:
        analytics:activity_id:course_id:timestamp:nonce
    """
    current_time = int(time.time())
    if abs(current_time - int(timestamp)) > settings.ANALYTICS_HMAC_WINDOW_SECONDS:
        return False

    canonical = f"analytics:{activity_id}:{course_id}:{timestamp}:{nonce}"
    computed = hmac.new(
        _hmac_secret().encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()

    return _constant_time_compare(computed, signature)


async def consume_nonce(
    db: AsyncSession,
    nonce: str,
    scope: str,
    ttl_seconds: Optional[int] = None,
) -> None:
    """
    Persiste el nonce y rechaza repeticiones.

    La ventana temporal por sí sola no impide que un atacante reutilice una
    firma capturada dentro de los 5 minutos. El nonce único en PostgreSQL
    cierra esa ventana incluso con varias réplicas de la API.
    """
    if not nonce or len(nonce) > 128:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Nonce inválido.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    existing = await db.execute(select(AuthNonce.id).where(AuthNonce.nonce == nonce))
    if existing.scalar_one_or_none() is not None:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Nonce ya utilizado (posible ataque de repetición).",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    now = datetime.utcnow()

    # Limpieza oportunista: evita que la tabla de nonces crezca sin límite.
    await db.execute(delete(AuthNonce).where(AuthNonce.expires_at < now))

    record = AuthNonce(
        nonce=nonce,
        scope=scope,
        created_at=now,
        expires_at=now + timedelta(seconds=ttl_seconds or settings.NONCE_TTL_SECONDS),
    )
    db.add(record)

    try:
        await db.commit()
    except IntegrityError:
        await db.rollback()
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Nonce ya utilizado (posible ataque de repetición).",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )


def create_access_token(data: Dict[str, Any], expires_delta: Optional[timedelta] = None) -> str:
    """Genera un token JWT firmado para la sesión activa de estudio."""
    to_encode = data.copy()
    now = datetime.utcnow()
    expire = now + (expires_delta or timedelta(minutes=settings.JWT_ACCESS_TOKEN_EXPIRE_MINUTES))
    to_encode.update({"exp": expire, "iat": now, "nbf": now})
    return jwt.encode(to_encode, _jwt_secret(), algorithm=settings.JWT_ALGORITHM)


def decode_access_token(token: str) -> Dict[str, Any]:
    """Decodifica y valida la firma y expiración del token JWT."""
    try:
        return jwt.decode(token, _jwt_secret(), algorithms=[settings.JWT_ALGORITHM])
    except JWTError:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Token de sesión inválido o expirado",
            headers={"WWW-Authenticate": "Bearer"},
        )


async def get_current_session(authorization: Optional[str] = Header(None)) -> Dict[str, Any]:
    """Dependencia de FastAPI para proteger endpoints requiriendo Bearer JWT."""
    if not authorization or not authorization.startswith("Bearer "):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Cabecera Authorization Bearer requerida",
            headers={"WWW-Authenticate": "Bearer"},
        )
    token = authorization.split(" ", 1)[1]
    payload = decode_access_token(token)

    required_claims = {"sub", "session_id", "activity_id", "course_id", "role"}
    if not required_claims.issubset(payload.keys()):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Token sin los claims de sesión requeridos.",
            headers={"WWW-Authenticate": "Bearer"},
        )

    return payload


def assert_session_claims(
    current_session: Dict[str, Any],
    session_id: Optional[int] = None,
    user_id: Optional[int] = None,
    activity_id: Optional[int] = None,
    course_id: Optional[int] = None,
) -> None:
    """
    Comprueba que el cuerpo de la petición pertenece al token emitido.

    Sin esta validación un estudiante podría escribir telemetría o responder
    intervenciones de otro usuario simplemente cambiando los IDs del payload.
    """
    checks = [
        ("session_id", session_id),
        ("activity_id", activity_id),
        ("course_id", course_id),
    ]
    for claim, expected in checks:
        if expected is not None and int(current_session.get(claim, -1)) != int(expected):
            raise HTTPException(
                status_code=status.HTTP_403_FORBIDDEN,
                detail=f"El claim '{claim}' no coincide con la sesión autenticada.",
            )

    if user_id is not None and str(current_session.get("sub")) != str(user_id):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="El usuario autenticado no coincide con el usuario de la petición.",
        )


async def authorize_analytics(
    request: Request,
    db: AsyncSession = Depends(get_db),
) -> Dict[str, Any]:
    """
    Autoriza el dashboard analítico por dos vías:

    1. JWT de un rol docente (interacción desde Moodle).
    2. Firma HMAC server-to-server emitida por report.php (api_client.php).
    """
    authorization = request.headers.get("Authorization")
    if authorization and authorization.startswith("Bearer "):
        payload = decode_access_token(authorization.split(" ", 1)[1])
        if payload.get("role") not in TEACHER_ROLES:
            raise HTTPException(
                status_code=status.HTTP_403_FORBIDDEN,
                detail="El dashboard analítico requiere un rol docente.",
            )
        return {"auth_type": "jwt", **payload}

    activity_header = request.headers.get("X-NeuroLearn-Activity")
    course_header = request.headers.get("X-NeuroLearn-Course")
    timestamp_header = request.headers.get("X-NeuroLearn-Timestamp")
    nonce_header = request.headers.get("X-NeuroLearn-Nonce")
    signature_header = request.headers.get("X-NeuroLearn-Signature")

    if not all([activity_header, course_header, timestamp_header, nonce_header, signature_header]):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Se requiere Bearer JWT docente o firma HMAC server-to-server.",
            headers={"WWW-Authenticate": "Bearer, HMAC-SHA256"},
        )

    try:
        activity_id = int(activity_header)
        course_id = int(course_header)
        timestamp = int(timestamp_header)
    except (TypeError, ValueError):
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="Cabeceras HMAC con formato inválido.",
        )

    if not verify_analytics_signature(
        activity_id=activity_id,
        course_id=course_id,
        timestamp=timestamp,
        nonce=nonce_header,
        signature=signature_header,
    ):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Firma HMAC del dashboard no válida o expirada.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    await consume_nonce(db, nonce_header, scope="analytics")
    return {
        "auth_type": "hmac",
        "activity_id": activity_id,
        "course_id": course_id,
    }


def verify_quizzes_sync_signature(
    activity_id: int,
    course_id: int,
    site_id: str,
    body_sha256: str,
    timestamp: int,
    nonce: str,
    signature: str,
) -> bool:
    """
    Valida la firma HMAC-SHA256 de sincronización de quizzes personalizados (Opción B).

    Canónico:
        sync_quizzes:activity_id:course_id:site_id:body_sha256:timestamp:nonce
    """
    current_time = int(time.time())
    if abs(current_time - int(timestamp)) > settings.HMAC_WINDOW_SECONDS:
        return False

    canonical = (
        f"sync_quizzes:{activity_id}:{course_id}:{site_id}:"
        f"{body_sha256}:{timestamp}:{nonce}"
    )
    computed = hmac.new(
        _hmac_secret().encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()

    return _constant_time_compare(computed, signature)


def verify_quizzes_status_signature(
    activity_id: int,
    course_id: int,
    site_id: str,
    timestamp: int,
    nonce: str,
    signature: str,
) -> bool:
    """
    Valida la firma HMAC-SHA256 para consultar el estado de sincronización de quizzes.

    Canónico:
        quizzes_status:activity_id:course_id:site_id:timestamp:nonce
    """
    current_time = int(time.time())
    if abs(current_time - int(timestamp)) > settings.HMAC_WINDOW_SECONDS:
        return False

    canonical = f"quizzes_status:{activity_id}:{course_id}:{site_id}:{timestamp}:{nonce}"
    computed = hmac.new(
        _hmac_secret().encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()

    return _constant_time_compare(computed, signature)


async def authorize_quizzes_sync(
    request: Request,
    db: AsyncSession = Depends(get_db),
) -> Dict[str, Any]:
    """
    Verifica cabeceras HMAC + integridad SHA-256 del cuerpo + anti-replay persistente
    para PUT /api/v1/activities/{activity_id}/quizzes/sync.
    """
    activity_header = request.headers.get("X-NeuroLearn-Activity")
    course_header = request.headers.get("X-NeuroLearn-Course")
    site_header = (request.headers.get("X-NeuroLearn-Site") or "default").strip() or "default"
    timestamp_header = request.headers.get("X-NeuroLearn-Timestamp")
    nonce_header = request.headers.get("X-NeuroLearn-Nonce")
    body_hash_header = request.headers.get("X-NeuroLearn-Body-Sha256")
    signature_header = request.headers.get("X-NeuroLearn-Signature")

    if not all([activity_header, course_header, timestamp_header, nonce_header, body_hash_header, signature_header]):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Cabeceras HMAC de sincronización de quizzes incompletas.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    try:
        activity_id = int(activity_header)
        course_id = int(course_header)
        timestamp = int(timestamp_header)
    except (TypeError, ValueError):
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="Cabeceras HMAC con formato inválido.",
        )

    raw_body = await request.body()
    computed_body_sha256 = hashlib.sha256(raw_body).hexdigest()
    if not _constant_time_compare(computed_body_sha256, body_hash_header):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="El hash SHA-256 del cuerpo no coincide con la cabecera firmada.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    if not verify_quizzes_sync_signature(
        activity_id=activity_id,
        course_id=course_id,
        site_id=site_header,
        body_sha256=computed_body_sha256,
        timestamp=timestamp,
        nonce=nonce_header,
        signature=signature_header,
    ):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Firma HMAC de sincronización de quizzes no válida o expirada.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    await consume_nonce(db, nonce_header, scope="quizzes_sync")
    return {
        "auth_type": "hmac",
        "activity_id": activity_id,
        "course_id": course_id,
        "site_id": site_header,
    }


async def authorize_quizzes_status(
    request: Request,
    db: AsyncSession = Depends(get_db),
) -> Dict[str, Any]:
    """Verifica firma HMAC server-to-server para GET /api/v1/activities/{id}/quizzes/status."""
    activity_header = request.headers.get("X-NeuroLearn-Activity")
    course_header = request.headers.get("X-NeuroLearn-Course")
    site_header = (request.headers.get("X-NeuroLearn-Site") or "default").strip() or "default"
    timestamp_header = request.headers.get("X-NeuroLearn-Timestamp")
    nonce_header = request.headers.get("X-NeuroLearn-Nonce")
    signature_header = request.headers.get("X-NeuroLearn-Signature")

    if not all([activity_header, course_header, timestamp_header, nonce_header, signature_header]):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Cabeceras HMAC de consulta de quizzes incompletas.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    try:
        activity_id = int(activity_header)
        course_id = int(course_header)
        timestamp = int(timestamp_header)
    except (TypeError, ValueError):
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="Cabeceras HMAC con formato inválido.",
        )

    if not verify_quizzes_status_signature(
        activity_id=activity_id,
        course_id=course_id,
        site_id=site_header,
        timestamp=timestamp,
        nonce=nonce_header,
        signature=signature_header,
    ):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Firma HMAC de consulta de quizzes no válida o expirada.",
            headers={"WWW-Authenticate": "HMAC-SHA256"},
        )

    await consume_nonce(db, nonce_header, scope="quizzes_status")
    return {
        "auth_type": "hmac",
        "activity_id": activity_id,
        "course_id": course_id,
        "site_id": site_header,
    }
