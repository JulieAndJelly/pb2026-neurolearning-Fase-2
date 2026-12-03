from typing import List, Dict, Any, Optional
from pydantic import BaseModel, Field


class RawEvent(BaseModel):
    tipo: str = Field(
        ...,
        description="Tipo de microevento: scroll, click, mousemove, keydown, touch, inactividad, visibilitychange",
    )
    timestamp: int = Field(..., description="Timestamp en milisegundos")
    metadatos: Optional[Dict[str, Any]] = Field(default_factory=dict, description="Metadatos motrices")


class BatchEventPayload(BaseModel):
    session_id: int
    user_id: int
    activity_id: int
    course_id: int
    site_id: str = Field(default="default", max_length=64)
    window_duration_sec: float = 5.0
    tiempo_permanencia_sec: float = 5.0
    min_reading_time_sec: float = 0.0
    attention_threshold: float = 0.40
    # Parámetros neurocognitivos v3 y origen de quizzes por actividad.
    # Por compatibilidad retroactiva con clientes v2.1, el default de API es
    # 'custom_with_fallback', mientras Moodle v3 envía explícitamente el modo
    # configurado en la actividad (por defecto 'custom_only').
    quiz_source_mode: str = Field(default="custom_with_fallback")
    cooldown_seconds: float = Field(default=90.0, ge=30.0, le=600.0)
    max_interventions: int = Field(default=4, ge=0, le=20)
    allow_repeat_questions: bool = Field(default=False)
    hysteresis_windows: int = Field(default=3, ge=1, le=10)
    modal_open: bool = Field(default=False)
    is_final_batch: bool = Field(default=False)
    events: List[RawEvent] = Field(default_factory=list)


class QuizOptionPayload(BaseModel):
    id: int
    pregunta: str
    opciones: List[str]
    dificultad: str
    tema: str


class BatchResponse(BaseModel):
    session_id: int
    attention_level: str
    attention_score: float
    probabilities: Dict[str, float]
    intervention_triggered: bool
    intervention_id: Optional[int] = None
    quiz_payload: Optional[QuizOptionPayload] = None
    inference_time_ms: float
    message: str


class InterventionResponseRequest(BaseModel):
    intervention_id: int
    respuesta_seleccionada: str
    tiempo_respuesta_seg: float = 0.0


class InterventionResponseResult(BaseModel):
    status: str
    es_correcta: bool
    feedback: str
    respuesta_correcta: str
