from typing import List, Optional
from pydantic import BaseModel, Field, field_validator, model_validator

MAX_QUESTIONS_PER_ACTIVITY = 100
ALLOWED_DIFFICULTIES = {"Facil", "Media", "Dificil"}


class CustomQuizItem(BaseModel):
    moodle_question_id: int = Field(..., ge=1, description="ID en mdl_neurolearn_questions")
    pregunta: str = Field(..., min_length=3, max_length=1000)
    opciones: List[str] = Field(..., min_length=2, max_length=6)
    correct_index: int = Field(..., ge=0, le=5)
    dificultad: str = Field(default="Media")
    tema: str = Field(default="General", max_length=100)
    explicacion: Optional[str] = Field(default=None, max_length=1000)
    activo: bool = Field(default=True)

    @field_validator("pregunta")
    @classmethod
    def clean_pregunta(cls, v: str) -> str:
        cleaned = v.strip()
        if len(cleaned) < 3:
            raise ValueError("La pregunta debe tener al menos 3 caracteres.")
        return cleaned

    @field_validator("opciones")
    @classmethod
    def clean_opciones(cls, v: List[str]) -> List[str]:
        cleaned = [opt.strip() for opt in v if isinstance(opt, str) and opt.strip()]
        if len(cleaned) < 2:
            raise ValueError("Cada pregunta requiere al menos 2 opciones no vacías.")
        if len(cleaned) > 6:
            raise ValueError("Cada pregunta admite como máximo 6 opciones.")
        lower_set = {opt.lower() for opt in cleaned}
        if len(lower_set) != len(cleaned):
            raise ValueError("No se permiten opciones duplicadas en la misma pregunta.")
        return cleaned

    @field_validator("dificultad")
    @classmethod
    def normalize_difficulty(cls, v: str) -> str:
        val = (v or "Media").strip().capitalize()
        mapping = {"Fácil": "Facil", "Facil": "Facil", "Media": "Media", "Difícil": "Dificil", "Dificil": "Dificil"}
        return mapping.get(val, "Media")

    @field_validator("tema")
    @classmethod
    def clean_tema(cls, v: str) -> str:
        return (v or "General").strip()[:100] or "General"

    @model_validator(mode="after")
    def validate_correct_index(self) -> "CustomQuizItem":
        if self.correct_index < 0 or self.correct_index >= len(self.opciones):
            raise ValueError(
                f"correct_index ({self.correct_index}) fuera de rango para {len(self.opciones)} opciones."
            )
        return self


class QuizSyncRequest(BaseModel):
    course_id: int = Field(..., ge=0)
    site_id: str = Field(default="default", min_length=1, max_length=64)
    questions: List[CustomQuizItem] = Field(default_factory=list, max_length=MAX_QUESTIONS_PER_ACTIVITY)

    @model_validator(mode="after")
    def validate_unique_ids(self) -> "QuizSyncRequest":
        ids = [q.moodle_question_id for q in self.questions]
        if len(set(ids)) != len(ids):
            raise ValueError("moodle_question_id no puede repetirse dentro del mismo lote de sincronización.")
        return self


class QuizSyncResponse(BaseModel):
    status: str
    site_id: str
    activity_id: int
    synced_count: int
    deactivated_count: int
    active_total: int


class QuizStatusResponse(BaseModel):
    site_id: str
    activity_id: int
    active_custom_count: int
    inactive_custom_count: int
    global_fallback_count: int
