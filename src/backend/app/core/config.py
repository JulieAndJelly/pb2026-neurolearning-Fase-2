import os
import secrets
from typing import List

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", case_sensitive=True, extra="ignore")

    PROJECT_NAME: str = "NeuroLearn Moodle Backend"
    ENVIRONMENT: str = "development"
    DEBUG: bool = False

    # Base de Datos de Analítica (Postgres)
    DATABASE_URL: str = (
        "postgresql+asyncpg://neuro_user:neuro_password@neurolearn_db:5432/neurolearn_db"
    )

    # Handshake Criptográfico Moodle <-> FastAPI.
    # Sin valor por defecto: debe configurarse por entorno y coincidir con
    # mod_neurolearn/secret_key en Moodle.
    MOODLE_NEUROLEARN_SECRET_KEY: str = ""

    # JWT Security Settings
    JWT_SECRET_KEY: str = ""
    JWT_ALGORITHM: str = "HS256"
    JWT_ACCESS_TOKEN_EXPIRE_MINUTES: int = 120

    # Ventanas anti-replay y vida de nonces persistidos.
    HMAC_WINDOW_SECONDS: int = 300
    ANALYTICS_HMAC_WINDOW_SECONDS: int = 300
    NONCE_TTL_SECONDS: int = 600

    # Fórmula de calificación consolidada.
    GRADE_WEIGHT_ATTENTION: float = 0.6
    GRADE_WEIGHT_RETENTION: float = 0.4

    # Orígenes CORS permitidos (lista JSON en la variable de entorno).
    CORS_ORIGINS: List[str] = [
        "http://localhost:8090",
        "http://127.0.0.1:8090",
        "http://localhost:8010",
        "http://127.0.0.1:8010",
    ]

    # Ruta del modelo de Machine Learning
    MODEL_PATH: str = os.getenv(
        "MODEL_PATH",
        os.path.join(
            os.path.dirname(os.path.dirname(os.path.dirname(__file__))),
            "ml",
            "models",
            "attention_model.pkl",
        ),
    )

    def missing_security_settings(self) -> List[str]:
        """Devuelve los secretos obligatorios que aún no están configurados."""
        required = {
            "MOODLE_NEUROLEARN_SECRET_KEY": self.MOODLE_NEUROLEARN_SECRET_KEY,
            "JWT_SECRET_KEY": self.JWT_SECRET_KEY,
        }
        return [name for name, value in required.items() if not value]

    def bootstrap_development_secrets(self) -> None:
        """
        En desarrollo permite arrancar sin .env generando secretos efímeros.

        En producción NO se generan: el arranque falla para evitar desplegar
        con claves débiles o inconsistentes entre Moodle y FastAPI.
        """
        missing = self.missing_security_settings()
        if not missing:
            return

        if self.ENVIRONMENT.lower() in {"production", "prod"}:
            raise RuntimeError(
                "Faltan secretos obligatorios en producción: " + ", ".join(missing)
            )

        for name in missing:
            setattr(self, name, secrets.token_urlsafe(48))
        print(
            "[SECURITY WARNING] Secretos efímeros generados para desarrollo: "
            + ", ".join(missing)
            + ". Configure .env y el plugin de Moodle para un entorno real."
        )


settings = Settings()
