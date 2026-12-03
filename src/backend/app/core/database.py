from sqlalchemy import text
from sqlalchemy.ext.asyncio import create_async_engine, async_sessionmaker, AsyncSession
from sqlalchemy.orm import declarative_base
from app.core.config import settings

# Engine asíncrono con pool de conexiones optimizado para PostgreSQL.
# En SQLite (pruebas unitarias/locales sin Postgres) no se aplican pool_size/max_overflow.
_engine_kwargs = {"echo": False}
if not settings.DATABASE_URL.startswith("sqlite"):
    _engine_kwargs.update({
        "pool_size": 20,
        "max_overflow": 30,
        "pool_pre_ping": True,
    })

engine = create_async_engine(settings.DATABASE_URL, **_engine_kwargs)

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

        # Migraciones idempotentes para instalaciones PostgreSQL previas sin Alembic.
        # create_all() no altera tablas existentes, por lo que las columnas nuevas de
        # v2.1 y v3.0 se agregan explícitamente cuando la base ya estaba creada.
        if conn.dialect.name == "postgresql":
            migrations = [
                "ALTER TABLE sesiones ADD COLUMN IF NOT EXISTS tiempo_activo_seg DOUBLE PRECISION NOT NULL DEFAULT 0",
                "ALTER TABLE sesiones ADD COLUMN IF NOT EXISTS site_id VARCHAR(64) NOT NULL DEFAULT 'default'",
                "ALTER TABLE quizzes ADD COLUMN IF NOT EXISTS site_id VARCHAR(64) NOT NULL DEFAULT 'default'",
                "ALTER TABLE quizzes ADD COLUMN IF NOT EXISTS moodle_activity_id INTEGER",
                "ALTER TABLE quizzes ADD COLUMN IF NOT EXISTS moodle_question_id INTEGER",
                "ALTER TABLE quizzes ADD COLUMN IF NOT EXISTS correct_index INTEGER",
                "ALTER TABLE quizzes ADD COLUMN IF NOT EXISTS activo BOOLEAN NOT NULL DEFAULT TRUE",
                "ALTER TABLE quizzes ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP",
                "ALTER TABLE intervenciones ADD COLUMN IF NOT EXISTS fecha_respuesta TIMESTAMP",
                "CREATE INDEX IF NOT EXISTS idx_sesion_site_activity ON sesiones (site_id, moodle_activity_id)",
                "CREATE INDEX IF NOT EXISTS idx_quiz_site_activity_activo ON quizzes (site_id, moodle_activity_id, activo)",
                "CREATE INDEX IF NOT EXISTS idx_quiz_site_activity_qid ON quizzes (site_id, moodle_activity_id, moodle_question_id)",
            ]
            for stmt in migrations:
                await conn.execute(text(stmt))
