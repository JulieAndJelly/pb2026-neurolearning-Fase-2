import os
import time
import joblib
import pandas as pd
from contextlib import asynccontextmanager
from fastapi import FastAPI, Request, status
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

from sqlalchemy import text
from app.core.config import settings
from app.core.database import async_session_maker, init_db
from app.core.seed import seed_database
from app.api.router import api_router

@asynccontextmanager
async def lifespan(app: FastAPI):
    """
    Gestor de Ciclo de Vida Lifespan de FastAPI:
    1. Inicializa el esquema de PostgreSQL de analítica.
    2. Ejecuta la siembra (seeding) de microquices de Active Recall.
    3. Carga el clasificador 'attention_model.pkl' en memoria RAM (app.state.model) UNA SOLA VEZ.
    4. Ejecuta inferencia de calentamiento (warmup) para garantizar latencias < 30ms.
    """
    print("[LIFESPAN] Iniciando NeuroLearn FastAPI Backend...")

    # 0. Secretos: en producción falla si faltan; en desarrollo genera efímeros.
    settings.bootstrap_development_secrets()

    # 1. Base de datos
    try:
        await init_db()
        await seed_database()
        print("[LIFESPAN] Base de datos de analítica inicializada.")
    except Exception as e:
        print(f"[LIFESPAN WARNING] No se pudo inicializar la base de datos de analítica de inmediato: {e}")

    # 2. Carga del Modelo de Machine Learning en RAM
    model_paths_to_try = [
        settings.MODEL_PATH,
        os.path.join(os.path.dirname(os.path.dirname(__file__)), "ml", "models", "attention_model.pkl"),
        os.path.join(os.path.dirname(__file__), "..", "ml", "models", "attention_model.pkl"),
        "/app/ml/models/attention_model.pkl"
    ]

    model_loaded = False
    for path in model_paths_to_try:
        if path and os.path.exists(path):
            print(f"[LIFESPAN] Cargando clasificador ML desde: {path}")
            t0 = time.perf_counter()
            app.state.model = joblib.load(path)
            load_time = (time.perf_counter() - t0) * 1000.0
            print(f"[LIFESPAN] Modelo cargado exitosamente en RAM ({load_time:.2f} ms). Clases: {app.state.model.classes_}")

            # Warmup
            dummy_df = pd.DataFrame([{
                "tiempo_inactividad_seg": 1.0,
                "frecuencia_clicks": 2.0,
                "velocidad_scroll_px_s": 150.0,
                "tiempo_permanencia_seg": 30.0,
                "cambios_pestana": 0
            }])
            app.state.model.predict_proba(dummy_df)
            print("[LIFESPAN] Inferencia de calentamiento (warmup) completada con éxito.")
            model_loaded = True
            break

    if not model_loaded:
        print("[LIFESPAN ALERTA] Modelo attention_model.pkl no encontrado. Operando en modo heurístico de respaldo.")
        app.state.model = None

    yield

    print("[LIFESPAN] Apagando NeuroLearn FastAPI Backend...")

app = FastAPI(
    title=settings.PROJECT_NAME,
    version="3.0.0",
    description="API Asíncrona de Neuroaprendizaje Adaptativo con Quizzes Personalizados por Actividad y Motor Neurocognitivo - PoliByte 2026",
    lifespan=lifespan
)

# Configuración de CORS para Moodle LMS
app.add_middleware(
    CORSMiddleware,
    allow_origins=settings.CORS_ORIGINS if isinstance(settings.CORS_ORIGINS, list) else ["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

app.include_router(api_router)

@app.get("/health", tags=["Salud"])
@app.get("/api/v1/health", tags=["Salud"])
async def health_check(request: Request):
    """Endpoint de verificación de salud para Docker healthcheck y monitoreo."""
    model_ready = getattr(request.app.state, "model", None) is not None
    db_connected = False
    try:
        async with async_session_maker() as db:
            await db.execute(text("SELECT 1"))
            db_connected = True
    except Exception:
        db_connected = False

    overall_status = "healthy" if db_connected else "degraded"
    http_status = status.HTTP_200_OK if db_connected else status.HTTP_503_SERVICE_UNAVAILABLE
    return JSONResponse(
        status_code=http_status,
        content={
            "status": overall_status,
            "model_loaded_in_ram": model_ready,
            "db_connected": db_connected,
            "version": "3.0.0",
            "timestamp": time.time(),
            "competition": "PoliByte Innovation Challenge 2026"
        }
    )
