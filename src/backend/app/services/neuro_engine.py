import json
import random
from datetime import datetime, timedelta
from typing import Tuple, Optional, Dict, Any
from sqlalchemy.ext.asyncio import AsyncSession
from sqlalchemy import select, and_
from app.core.config import settings
from app.models.analytics_models import Sesion, AttentionScore, Intervencion, Quiz
from app.schemas.event_schemas import QuizOptionPayload

COOLDOWN_SECONDS_BETWEEN_INTERVENTIONS = 30.0

class NeurocognitiveEngine:
    """
    Motor neurocognitivo basado en principios de:
    - Atención Sostenida y Fatiga Mental
    - Active Recall (recuperación deliberada de memoria)
    - Teoría de Carga Cognitiva de Sweller (cooldown para no saturar al estudiante)
    """

    @staticmethod
    def calculate_attention_score(
        prediction: str,
        probabilities: Dict[str, float]
    ) -> float:
        """
        Calcula un score continuo normalizado de 0.0 a 1.0.
        """
        p_alta = probabilities.get("Alta", 0.0)
        p_media = probabilities.get("Media", 0.0)
        p_baja = probabilities.get("Baja", 0.0)

        score = (p_alta * 1.0) + (p_media * 0.55) + (p_baja * 0.15)
        return round(float(min(max(score, 0.0), 1.0)), 3)

    @staticmethod
    async def evaluate_intervention_trigger(
        session_id: int,
        attention_level: str,
        attention_score: float,
        db: AsyncSession,
        attention_threshold: float = 0.40,
        elapsed_sec: float = 0.0,
        min_reading_time_sec: float = 0.0
    ) -> Tuple[bool, Optional[int], Optional[QuizOptionPayload], str]:
        """
        Evalúa si la caída en la atención amerita el despliegue de un microquiz sobre Moodle.
        Retorna: (trigger_intervention, intervention_id, quiz_payload, reason)
        """
        # El tiempo mínimo de lectura es una regla pedagógica de la actividad:
        # no interrumpir al estudiante antes de que haya asimilado el contenido.
        if float(elapsed_sec) < float(min_reading_time_sec or 0.0):
            return False, None, None, "Tiempo mínimo de lectura aún no alcanzado."

        threshold = min(max(float(attention_threshold or 0.40), 0.10), 0.90)

        # Si la atención es adecuada, no interrumpir el flujo de lectura.
        if attention_level != "Baja" and attention_score >= threshold:
            return False, None, None, "Nivel de atención adecuado para la asimilación."

        # Regla de Cooldown: Evitar sobrecarga cognitiva si hubo intervención reciente
        cutoff_time = datetime.utcnow() - timedelta(seconds=COOLDOWN_SECONDS_BETWEEN_INTERVENTIONS)
        recent_stmt = select(Intervencion).where(
            and_(
                Intervencion.sesion_id == session_id,
                Intervencion.fecha >= cutoff_time
            )
        )
        recent_res = await db.execute(recent_stmt)
        if recent_res.scalars().first():
            return False, None, None, "Intervención pausada por regla de cooldown neurocognitivo (30s)."

        # Verificar si hay intervención pendiente sin responder
        pending_stmt = select(Intervencion).where(
            and_(
                Intervencion.sesion_id == session_id,
                Intervencion.estado == "pendiente"
            )
        )
        pending_res = await db.execute(pending_stmt)
        pending_interv = pending_res.scalars().first()
        if pending_interv:
            quiz_stmt = select(Quiz).where(Quiz.id == pending_interv.quiz_id)
            q_res = await db.execute(quiz_stmt)
            q = q_res.scalar_one_or_none()
            if q:
                payload = QuizOptionPayload(
                    id=q.id,
                    pregunta=q.pregunta,
                    opciones=json.loads(q.opciones_json),
                    dificultad=q.dificultad,
                    tema=q.tema
                )
                return True, pending_interv.id, payload, "Estímulo de Active Recall pendiente de respuesta."

        # Seleccionar pregunta no utilizada previamente en la sesión
        used_stmt = select(Intervencion.quiz_id).where(Intervencion.sesion_id == session_id)
        used_res = await db.execute(used_stmt)
        used_ids = set(used_res.scalars().all())

        all_quizzes_stmt = select(Quiz)
        all_res = await db.execute(all_quizzes_stmt)
        all_quizzes = all_res.scalars().all()

        available = [q for q in all_quizzes if q.id not in used_ids]
        selected_quiz = random.choice(available) if available else (random.choice(all_quizzes) if all_quizzes else None)

        if not selected_quiz:
            return False, None, None, "Banco de microquices vacío."

        # Registrar nueva intervención pendiente
        nueva_intervencion = Intervencion(
            sesion_id=session_id,
            quiz_id=selected_quiz.id,
            tipo="microquiz",
            fecha=datetime.utcnow(),
            estado="pendiente"
        )
        db.add(nueva_intervencion)
        await db.flush()

        payload = QuizOptionPayload(
            id=selected_quiz.id,
            pregunta=selected_quiz.pregunta,
            opciones=json.loads(selected_quiz.opciones_json),
            dificultad=selected_quiz.dificultad,
            tema=selected_quiz.tema
        )

        return True, nueva_intervencion.id, payload, "Baja atención detectada: reactivación neuronal mediante Active Recall disparada."

    @staticmethod
    async def compute_session_summary(
        session_id: int,
        db: AsyncSession,
        min_reading_time_sec: float = 0.0,
        grade_max: float = 100.0
    ) -> Optional[Dict[str, Any]]:
        """
        Consolida una sesión: valida el tiempo mínimo, calcula atención retenida,
        microquices y calificación final, y marca la sesión como completada.

        La nota se calcula SIEMPRE en el servidor a partir de datos persistidos;
        nunca se acepta una calificación enviada por el cliente.
        """
        session = await db.get(Sesion, session_id)
        if not session:
            return None

        now = datetime.utcnow()

        # Tiempo real de lectura reportado por la telemetría. Si no hay
        # telemetría (p. ej. sesión abierta sin eventos) no se puede acreditar
        # el tiempo mínimo aunque haya pasado tiempo de pared. Se acota también
        # con el reloj de pared como defensa adicional.
        wall_elapsed = max(0.0, (now - session.fecha_inicio).total_seconds())
        active_sec = min(float(session.tiempo_activo_seg or 0.0), wall_elapsed + 5.0)
        if active_sec < float(min_reading_time_sec or 0.0):
            return {
                "completed": False,
                "attention_average": 0.0,
                "quizzes_answered": 0,
                "quizzes_correct": 0,
                "final_grade": 0.0,
                "grademax": float(grade_max),
                "message": "Tiempo mínimo de lectura no alcanzado.",
            }

        scores_res = await db.execute(
            select(AttentionScore.score).where(AttentionScore.sesion_id == session_id)
        )
        scores = [float(score) for score in scores_res.scalars().all()]
        attention_average = (sum(scores) / len(scores)) * 100.0 if scores else 0.0

        interventions_res = await db.execute(
            select(Intervencion).where(Intervencion.sesion_id == session_id)
        )
        interventions = interventions_res.scalars().all()
        answered = [item for item in interventions if item.estado == "respondida"]
        correct = [item for item in answered if item.es_correcta]

        quizzes_answered = len(answered)
        quizzes_correct = len(correct)
        retention = (quizzes_correct / quizzes_answered) if quizzes_answered else 0.0

        attention_norm = max(0.0, min(1.0, attention_average / 100.0))

        if quizzes_answered:
            final_grade = float(grade_max) * (
                settings.GRADE_WEIGHT_ATTENTION * attention_norm
                + settings.GRADE_WEIGHT_RETENTION * retention
            )
        else:
            # Si el motor nunca disparó un microquiz (atención sostenida), no
            # existe evidencia de retención que penalice al estudiante: la nota
            # se calcula únicamente con la atención observada.
            final_grade = float(grade_max) * attention_norm

        final_grade = round(max(0.0, min(float(grade_max), final_grade)), 2)

        if session.estado != "completada":
            session.estado = "completada"
            session.fecha_fin = now
            await db.commit()

        return {
            "completed": True,
            "attention_average": round(attention_average, 2),
            "quizzes_answered": quizzes_answered,
            "quizzes_correct": quizzes_correct,
            "final_grade": final_grade,
            "grademax": round(float(grade_max), 2),
            "message": "Sesión consolidada y calificación calculada.",
        }
