from sqlalchemy import text
from sqlalchemy.ext.asyncio import create_async_engine, async_sessionmaker, AsyncSession
from sqlalchemy.orm import declarative_base
from app.core.config import settings

# Engine asíncrono con pool de conexiones optimizado para concurrencia incremental
engine = create_async_engine(
    settings.DATABASE_URL,
    echo=False,
    pool_size=20,
    max_overflow=30,
    pool_pre_ping=True
)

async_session_maker = async_sessionmaker(
    engine,
    class_=AsyncSession,
    expire_on_commit=False
)

Base = declarative_base()

async def get_db():
    """Generador asíncrono de sesiones de base de datos para dependencias FastAPI."""
    async with async_session_maker() as session:
        try:
            yield session
        finally:
            await session.close()

async def init_db():
    """Inicializa el esquema de tablas en la base de datos de analítica si no existen."""
    # Importar los modelos garantiza que estén registrados en Base.metadata.
    from app.models import analytics_models  # noqa: F401

    async with engine.begin() as conn:
        await conn.run_sync(Base.metadata.create_all)

        # Migración idempotente para instalaciones previas sin Alembic.
        # create_all() no altera tablas existentes, por lo que la columna nueva
        # se agrega explícitamente cuando la base ya estaba creada.
        await conn.execute(text(
            "ALTER TABLE sesiones "
            "ADD COLUMN IF NOT EXISTS tiempo_activo_seg DOUBLE PRECISION NOT NULL DEFAULT 0"
        ))
