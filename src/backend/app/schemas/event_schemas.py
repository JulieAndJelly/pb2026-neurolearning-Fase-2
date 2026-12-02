from typing import List, Dict, Any, Optional
from pydantic import BaseModel, Field

class RawEvent(BaseModel):
    tipo: str = Field(..., description="Tipo de microevento: scroll, click, mousemove, inactividad, visibilitychange")
    timestamp: int = Field(..., description="Timestamp en milisegundos")
    metadatos: Optional[Dict[str, Any]] = Field(default_factory=dict, description="Metadatos motrices")

class BatchEventPayload(BaseModel):
    session_id: int
    user_id: int
    activity_id: int
    course_id: int
    window_duration_sec: float = 5.0
    tiempo_permanencia_sec: float = 5.0
    min_reading_time_sec: float = 0.0
    attention_threshold: float = 0.40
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
