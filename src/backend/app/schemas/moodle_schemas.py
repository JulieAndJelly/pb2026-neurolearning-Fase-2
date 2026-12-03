from typing import List, Dict, Any, Optional
from pydantic import BaseModel, Field

class MoodleAuthRequest(BaseModel):
    user_id: int = Field(..., description="ID del usuario en Moodle")
    activity_id: int = Field(..., description="ID de la instancia de actividad mod_neurolearn")
    course_id: int = Field(..., description="ID del curso de Moodle")
    site_id: str = Field(default="default", max_length=64, description="Identificador de sitio/campus Moodle")
    role: str = Field(default="student", description="Rol del usuario ('student' o 'teacher')")
    timestamp: int = Field(..., description="Timestamp UNIX en segundos")
    nonce: str = Field(..., description="Cadena aleatoria anti-repetición")
    signature: str = Field(..., description="Firma HMAC-SHA256 generada por Moodle PHP")

class MoodleAuthResponse(BaseModel):
    access_token: str
    token_type: str = "bearer"
    session_id: int
    expires_in: int = 7200
    role: str

class TimelinePoint(BaseModel):
    timestamp: str
    score: float
    level: str

class ActivityAnalyticsResponse(BaseModel):
    activity_id: int
    total_students: int
    average_attention: float
    interventions_count: int
    timeline: List[TimelinePoint]

class FinalizeSessionRequest(BaseModel):
    user_id: int = Field(..., description="ID del usuario en Moodle")
    activity_id: int = Field(..., description="ID de la instancia mod_neurolearn")
    course_id: int = Field(..., description="ID del curso de Moodle")
    min_reading_time: int = Field(default=0, description="Tiempo mínimo de lectura en segundos")
    grade_max: float = Field(default=100.0, description="Calificación máxima de la actividad")
    timestamp: int = Field(..., description="Timestamp UNIX en segundos")
    nonce: str = Field(..., description="Cadena aleatoria anti-repetición")
    signature: str = Field(..., description="Firma HMAC-SHA256 server-to-server")

class FinalizeSessionResponse(BaseModel):
    completed: bool
    attention_average: float
    quizzes_answered: int
    quizzes_correct: int
    final_grade: float
    grademax: float
    message: str
