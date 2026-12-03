from datetime import datetime
from sqlalchemy import Column, Integer, String, Float, Boolean, DateTime, Text, ForeignKey, Index
from sqlalchemy.orm import relationship
from app.core.database import Base

class Sesion(Base):
    __tablename__ = "sesiones"

    id = Column(Integer, primary_key=True, index=True)
    site_id = Column(String(64), default="default", nullable=False, index=True)
    moodle_user_id = Column(Integer, nullable=False, index=True)
    moodle_activity_id = Column(Integer, nullable=False, index=True)
    moodle_course_id = Column(Integer, nullable=False)
    role = Column(String(30), default="student", nullable=False)
    estado = Column(String(20), default="activa", nullable=False) # activa, completada, inactiva
    fecha_inicio = Column(DateTime, default=datetime.utcnow, nullable=False)
    fecha_fin = Column(DateTime, nullable=True)
    # Tiempo real de lectura reportado por el tracker (máximo acumulado).
    # Se usa para validar el tiempo mínimo de lectura de la actividad, en lugar
    # de confiar únicamente en el tiempo de pared entre handshake y finalización.
    tiempo_activo_seg = Column(Float, default=0.0, nullable=False)

    # Relaciones
    eventos = relationship("Evento", back_populates="sesion", cascade="all, delete-orphan")
    attention_scores = relationship("AttentionScore", back_populates="sesion", cascade="all, delete-orphan")
    intervenciones = relationship("Intervencion", back_populates="sesion", cascade="all, delete-orphan")

    __table_args__ = (
        Index("idx_sesion_moodle", "moodle_activity_id", "moodle_user_id"),
        Index("idx_sesion_site_activity", "site_id", "moodle_activity_id"),
    )

class Evento(Base):
    __tablename__ = "eventos"

    id = Column(Integer, primary_key=True, index=True)
    sesion_id = Column(Integer, ForeignKey("sesiones.id", ondelete="CASCADE"), nullable=False, index=True)
    tipo = Column(String(50), nullable=False) # scroll, click, mousemove, inactividad, visibilitychange
    fecha = Column(DateTime, default=datetime.utcnow, nullable=False)
    metadatos_json = Column(Text, nullable=True)

    sesion = relationship("Sesion", back_populates="eventos")

    __table_args__ = (
        Index("idx_evento_sesion_fecha", "sesion_id", "fecha"),
    )

class AttentionScore(Base):
    __tablename__ = "attention_scores"

    id = Column(Integer, primary_key=True, index=True)
    sesion_id = Column(Integer, ForeignKey("sesiones.id", ondelete="CASCADE"), nullable=False, index=True)
    score = Column(Float, nullable=False) # 0.0 a 1.0
    nivel = Column(String(20), nullable=False) # Alta, Media, Baja
    latencia_ms = Column(Float, default=0.0)
    fecha = Column(DateTime, default=datetime.utcnow, nullable=False)

    sesion = relationship("Sesion", back_populates="attention_scores")

    __table_args__ = (
        Index("idx_attention_sesion_fecha", "sesion_id", "fecha"),
    )

class Quiz(Base):
    __tablename__ = "quizzes"

    id = Column(Integer, primary_key=True, index=True)
    site_id = Column(String(64), default="default", nullable=False, index=True)
    moodle_activity_id = Column(Integer, nullable=True, index=True) # NULL = banco global demo
    moodle_question_id = Column(Integer, nullable=True, index=True) # ID fuente en mdl_neurolearn_questions
    pregunta = Column(Text, nullable=False)
    opciones_json = Column(Text, nullable=False) # JSON array: ["Opción A", "Opción B", ...]
    correct_index = Column(Integer, nullable=True) # Índice 0-based en opciones_json
    respuesta_correcta = Column(Text, nullable=False)
    dificultad = Column(String(20), default="Media") # Facil, Media, Dificil
    tema = Column(String(100), default="General")
    explicacion = Column(Text, nullable=True)
    activo = Column(Boolean, default=True, nullable=False, index=True)
    updated_at = Column(DateTime, default=datetime.utcnow, nullable=False)

    intervenciones = relationship("Intervencion", back_populates="quiz")

    __table_args__ = (
        Index("idx_quiz_site_activity_activo", "site_id", "moodle_activity_id", "activo"),
        Index("idx_quiz_site_activity_qid", "site_id", "moodle_activity_id", "moodle_question_id"),
    )

class Intervencion(Base):
    __tablename__ = "intervenciones"

    id = Column(Integer, primary_key=True, index=True)
    sesion_id = Column(Integer, ForeignKey("sesiones.id", ondelete="CASCADE"), nullable=False, index=True)
    quiz_id = Column(Integer, ForeignKey("quizzes.id"), nullable=False, index=True)
    tipo = Column(String(50), default="microquiz", nullable=False)
    fecha = Column(DateTime, default=datetime.utcnow, nullable=False)
    fecha_respuesta = Column(DateTime, nullable=True) # Instante real en que el estudiante respondió
    estado = Column(String(20), default="pendiente", nullable=False) # pendiente, respondida, ignorada
    respuesta_dada = Column(Text, nullable=True)
    tiempo_respuesta_seg = Column(Float, nullable=True)
    es_correcta = Column(Boolean, nullable=True)

    sesion = relationship("Sesion", back_populates="intervenciones")
    quiz = relationship("Quiz", back_populates="intervenciones")

    __table_args__ = (
        Index("idx_intervencion_sesion_estado", "sesion_id", "estado", "fecha"),
    )


class AuthNonce(Base):
    """
    Nonces HMAC ya consumidos.

    Persistirlos en PostgreSQL (en lugar de una ventana temporal en memoria)
    impide que una firma capturada se reutilice incluso tras reiniciar la API
    o en un despliegue con múltiples réplicas.
    """

    __tablename__ = "auth_nonces"

    id = Column(Integer, primary_key=True, index=True)
    nonce = Column(String(128), nullable=False, unique=True, index=True)
    scope = Column(String(50), nullable=False, index=True)
    created_at = Column(DateTime, default=datetime.utcnow, nullable=False)
    expires_at = Column(DateTime, nullable=False, index=True)

    __table_args__ = (
        Index("idx_nonce_scope_expiry", "scope", "expires_at"),
    )

