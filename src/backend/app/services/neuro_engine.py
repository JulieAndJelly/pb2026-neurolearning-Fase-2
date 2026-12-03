import json
import random
from datetime import datetime, timedelta
from typing import Any, Dict, Optional, Tuple

from sqlalchemy import and_, select
from sqlalchemy.ext.asyncio import AsyncSession

from app.core.config import settings
from app.models.analytics_models import AttentionScore, Intervencion, Quiz, Sesion
from app.schemas.event_schemas import QuizOptionPayload

# Tiempo base recomendado según neurociencia cognitiva (Sweller / Task-Switching):
# mínimo 90 s de período refractario tras responder el modal, con backoff progresivo +50%.
DEFAULT_COOLDOWN_SECONDS = 90.0
COOLDOWN_BACKOFF_FACTOR = 0.5
DEFAULT_HYSTERESIS_WINDOWS = 3
DEFAULT_MAX_INTERVENTIONS = 4


class NeurocognitiveEngine:
    """
    Motor neurocognitivo basado en principios de:
    - Atención Sostenida y Fatiga Mental (histéresis sostenida, no ventanas aisladas)
    - Active Recall (recuperación deliberada con banco específico del Tema X)
    - Teoría de Carga Cognitiva de Sweller (período refractario post-respuesta y backoff)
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
    def compute_effective_cooldown(base_cooldown_sec: float, answered_count: int) -> float:
        """
        Calcula el período refractario efectivo con backoff progresivo (+50% por quiz adicional).
        Ejemplo con base 90 s: tras 1er quiz -> 90 s; tras 2do -> 135 s; tras 3ro -> 180 s.
        """
        base = max(30.0, min(600.0, float(base_cooldown_sec or DEFAULT_COOLDOWN_SECONDS)))
        if answered_count <= 1:
            return base
        return round(base * (1.0 + COOLDOWN_BACKOFF_FACTOR * (answered_count - 1)), 2)

    @staticmethod
    async def evaluate_intervention_trigger(
        session_id: int,
        attention_level: str,
        attention_score: float,
        db: AsyncSession,
        attention_threshold: float = 0.40,
        elapsed_sec: float = 0.0,
        min_reading_time_sec: float = 0.0,
        activity_id: Optional[int] = None,
        site_id: str = "default",
        quiz_source_mode: str = "custom_with_fallback",
        cooldown_seconds: float = DEFAULT_COOLDOWN_SECONDS,
        max_interventions: int = DEFAULT_MAX_INTERVENTIONS,
        allow_repeat_questions: bool = False,
        hysteresis_windows: int = DEFAULT_HYSTERESIS_WINDOWS,
        modal_open: bool = False,
    ) -> Tuple[bool, Optional[int], Optional[QuizOptionPayload], str]:
        """
        Evalúa si una caída SOSTENIDA de atención amerita un microquiz del Tema X.
        Retorna: (trigger_intervention, intervention_id, quiz_payload, reason)
        """
        # 1. Nunca interrumpir si el modal ya está abierto en el cliente.
        if modal_open:
            return False, None, None, "Modal de Active Recall actualmente abierto; disparo en pausa."

        # 2. Colchón inicial pedagógico: respetar tiempo mínimo antes del primer quiz.
        if float(elapsed_sec) < float(min_reading_time_sec or 0.0):
            return False, None, None, "Tiempo mínimo de lectura aún no alcanzado."

        threshold = min(max(float(attention_threshold or 0.40), 0.10), 0.90)

        # 3. Evaluación coherente con el umbral configurado por el docente.
        # (Corrige el bug de v2.1 donde `attention_level == 'Baja'` anulaba el umbral.)
        if float(attention_score) >= threshold:
            return False, None, None, "Nivel de atención adecuado para la asimilación."

        # 4. Consultar historial de intervenciones de la sesión.
        interv_stmt = (
            select(Intervencion)
            .where(Intervencion.sesion_id == session_id)
            .order_by(Intervencion.id.desc())
        )
        interv_res = await db.execute(interv_stmt)
        session_interventions = list(interv_res.scalars().all())

        # 4a. Si hay una intervención pendiente sin responder, no crear otra nueva.
        pending_interv = next((i for i in session_interventions if i.estado == "pendiente"), None)
        if pending_interv:
            # Si fue creada muy recientemente (< 20s), no re-spamear; si es más antigua
            # (ej. el alumno recargó la página), re-entregar la misma pregunta pendiente.
            if (datetime.utcnow() - pending_interv.fecha) < timedelta(seconds=20):
                return False, None, None, "Intervención pendiente ya desplegada."
            quiz_stmt = select(Quiz).where(Quiz.id == pending_interv.quiz_id)
            q = (await db.execute(quiz_stmt)).scalar_one_or_none()
            if q:
                payload = QuizOptionPayload(
                    id=q.id,
                    pregunta=q.pregunta,
                    opciones=json.loads(q.opciones_json),
                    dificultad=q.dificultad,
                    tema=q.tema,
                )
                return True, pending_interv.id, payload, "Estímulo de Active Recall pendiente de respuesta."
            return False, None, None, "Intervención pendiente sin pregunta asociada."

        # 4b. Tope máximo de intervenciones por sesión.
        answered_interventions = [i for i in session_interventions if i.estado == "respondida"]
        answered_count = len(answered_interventions)
        if max_interventions > 0 and answered_count >= max_interventions:
            return (
                False,
                None,
                None,
                f"Tope máximo de intervenciones alcanzado ({max_interventions} por sesión).",
            )

        # 4c. Período refractario (cooldown) REAL medido desde la RESPUESTA/CIERRE del último quiz
        #     con backoff progresivo (+50% por cada intervención adicional).
        if answered_interventions:
            last_answered = max(
                answered_interventions,
                key=lambda item: item.fecha_respuesta or item.fecha,
            )
            reference_time = last_answered.fecha_respuesta or last_answered.fecha
            effective_cooldown = NeurocognitiveEngine.compute_effective_cooldown(
                cooldown_seconds, answered_count
            )
            elapsed_since_answer = (datetime.utcnow() - reference_time).total_seconds()
            if elapsed_since_answer < effective_cooldown:
                remaining = int(max(1, round(effective_cooldown - elapsed_since_answer)))
                return (
                    False,
                    None,
                    None,
                    f"Descanso neurocognitivo activo ({remaining}s restantes de {int(effective_cooldown)}s).",
                )

        # 5. Histéresis sostenida: exigir K lotes consecutivos por debajo del umbral
        #    (ej. K=3 -> 15 segundos continuos) para evitar falsos positivos por pausas de lectura.
        required_windows = max(1, min(10, int(hysteresis_windows or DEFAULT_HYSTERESIS_WINDOWS)))
        if required_windows > 1:
            recent_scores_stmt = (
                select(AttentionScore.score)
                .where(AttentionScore.sesion_id == session_id)
                .order_by(AttentionScore.id.desc())
                .limit(required_windows)
            )
            recent_scores = list((await db.execute(recent_scores_stmt)).scalars().all())
            if len(recent_scores) < required_windows or any(float(s) >= threshold for s in recent_scores):
                return (
                    False,
                    None,
                    None,
                    f"Caída puntual observada; esperando persistencia sostenida ({required_windows} ventanas).",
                )

        # 6. Selección estricta de banco de preguntas del Tema X (Opción B).
        used_ids = {i.quiz_id for i in session_interventions}
        site_key = (site_id or "default").strip() or "default"
        candidate_quizzes = []

        if activity_id is not None:
            custom_stmt = select(Quiz).where(
                and_(
                    Quiz.site_id == site_key,
                    Quiz.moodle_activity_id == int(activity_id),
                    Quiz.activo.is_(True),
                )
            )
            candidate_quizzes = list((await db.execute(custom_stmt)).scalars().all())

        # Si la actividad no tiene quizzes propios:
        # - 'custom_only': NO dispara preguntas genéricas (evita contaminación temática).
        # - 'custom_with_fallback': recurre al banco global demo (moodle_activity_id IS NULL).
        if not candidate_quizzes:
            if quiz_source_mode == "custom_only":
                return (
                    False,
                    None,
                    None,
                    "Actividad en modo solo-personalizado sin preguntas cargadas para este tema.",
                )
            fallback_stmt = select(Quiz).where(
                and_(
                    Quiz.moodle_activity_id.is_(None),
                    Quiz.activo.is_(True),
                )
            )
            candidate_quizzes = list((await db.execute(fallback_stmt)).scalars().all())

        if not candidate_quizzes:
            return False, None, None, "Banco de microquices vacío."

        available = [q for q in candidate_quizzes if q.id not in used_ids]
        if available:
            selected_quiz = random.choice(available)
        elif allow_repeat_questions:
            selected_quiz = random.choice(candidate_quizzes)
        else:
            return (
                False,
                None,
                None,
                "Todas las preguntas del banco de esta actividad ya fueron aplicadas en la sesión.",
            )

        # 7. Registrar nueva intervención pendiente.
        nueva_intervencion = Intervencion(
            sesion_id=session_id,
            quiz_id=selected_quiz.id,
            tipo="microquiz",
            fecha=datetime.utcnow(),
            estado="pendiente",
        )
        db.add(nueva_intervencion)
        await db.flush()

        payload = QuizOptionPayload(
            id=selected_quiz.id,
            pregunta=selected_quiz.pregunta,
            opciones=json.loads(selected_quiz.opciones_json),
            dificultad=selected_quiz.dificultad,
            tema=selected_quiz.tema,
        )

        return (
            True,
            nueva_intervencion.id,
            payload,
            "Baja atención sostenida detectada: reactivación neuronal mediante Active Recall disparada.",
        )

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
        """
        session = await db.get(Sesion, session_id)
        if not session:
            return None

        now = datetime.utcnow()

        # Si la sesión ya fue completada previamente, responder de forma idempotente
        # sin rechazar reintentos del cliente.
        if session.estado != "completada":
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

        # Nunca exigir completar todos los quizzes configurados: cualquier quiz
        # pendiente al momento de cerrar la sesión pasa a 'ignorada' para permitir
        # guardar y salir limpiamente con los quizzes ya respondidos (0, 1 o N).
        dirty_pending = False
        for item in interventions:
            if item.estado == "pendiente":
                item.estado = "ignorada"
                dirty_pending = True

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
            final_grade = float(grade_max) * attention_norm

        final_grade = round(max(0.0, min(float(grade_max), final_grade)), 2)

        if session.estado != "completada" or dirty_pending:
            session.estado = "completada"
            if session.fecha_fin is None:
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
