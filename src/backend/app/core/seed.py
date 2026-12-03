import json
from sqlalchemy import select
from app.core.database import async_session_maker
from app.models.analytics_models import Quiz

DEFAULT_QUIZZES = [
    {
        "pregunta": "¿Cuál es la función principal de la corteza prefrontal durante el proceso de aprendizaje activo?",
        "opciones_json": json.dumps([
            "Control de la atención sostenida, memoria de trabajo y toma de decisiones",
            "Procesamiento exclusivo de señales visuales primarias",
            "Almacenamiento permanente e inmediato de recuerdos autobiográficos",
            "Regulación involuntaria de reflejos motrices básicos"
        ]),
        "respuesta_correcta": "Control de la atención sostenida, memoria de trabajo y toma de decisiones",
        "dificultad": "Media",
        "tema": "Neurociencia del Aprendizaje",
        "explicacion": "La corteza prefrontal orquesta la atención ejecutiva y la memoria operativa, elementos indispensables para la asimilación profunda de nuevos conceptos."
    },
    {
        "pregunta": "¿Por qué el principio de 'Active Recall' (recuperación activa) es superior a la relectura pasiva?",
        "opciones_json": json.dumps([
            "Obliga al cerebro a reconstruir rutas sinápticas, consolidando la memoria a largo plazo",
            "Reduce el gasto energético cerebral al no requerir esfuerzo cognitivo",
            "Permite memorizar textos idénticos de manera más veloz sin comprenderlos",
            "Elimina la necesidad de repasar el material en el futuro"
        ]),
        "respuesta_correcta": "Obliga al cerebro a reconstruir rutas sinápticas, consolidando la memoria a largo plazo",
        "dificultad": "Media",
        "tema": "Active Recall & Retención",
        "explicacion": "Forzar la evocación deliberada de un concepto consolida las huellas mnémicas mediante potenciación a largo plazo (LTP), multiplicando la retención duradera."
    },
    {
        "pregunta": "¿Qué postula la Teoría de la Carga Cognitiva de Sweller en entornos virtuales de aprendizaje?",
        "opciones_json": json.dumps([
            "La memoria de trabajo tiene una capacidad limitada que no debe saturarse con estímulos irrelevantes",
            "La memoria a largo plazo no puede almacenar más de siete elementos conceptuales",
            "Los estudiantes aprenden mejor cuando reciben múltiples notificaciones simultáneas",
            "El esfuerzo mental debe eliminarse por completo del diseño instruccional"
        ]),
        "respuesta_correcta": "La memoria de trabajo tiene una capacidad limitada que no debe saturarse con estímulos irrelevantes",
        "dificultad": "Media",
        "tema": "Psicología Cognitiva",
        "explicacion": "La memoria operativa procesa solo una cantidad restringida de información a la vez. Reducir la carga cognitiva extraña permite destinar recursos al aprendizaje germano."
    },
    {
        "pregunta": "¿Cuál es el rol de los periodos de 'cooldown' o enfriamiento entre micro-intervenciones educativas?",
        "opciones_json": json.dumps([
            "Prevenir la fatiga mental y evitar la sobrecarga cognitiva por interrupciones continuas",
            "Aumentar artificialmente el tiempo que el estudiante pasa frente a la pantalla",
            "Limitar la cantidad de preguntas que un alumno puede responder en un examen",
            "Obligar al estudiante a reiniciar su sesión de Moodle periódicamente"
        ]),
        "respuesta_correcta": "Prevenir la fatiga mental y evitar la sobrecarga cognitiva por interrupciones continuas",
        "dificultad": "Facil",
        "tema": "Diseño Neuroeducativo",
        "explicacion": "Establecer intervalos mínimos de reposo entre estímulos impide que el estudiante sienta frustración o sobre-estimulación, protegiendo su foco de atención."
    }
]

async def seed_database():
    """Siembra idempotente de preguntas globales de respaldo (moodle_activity_id IS NULL)."""
    async with async_session_maker() as db:
        res = await db.execute(select(Quiz).where(Quiz.moodle_activity_id.is_(None)))
        existing = res.scalars().all()
        if not existing:
            for q_data in DEFAULT_QUIZZES:
                quiz = Quiz(
                    site_id="default",
                    moodle_activity_id=None,
                    correct_index=0,
                    activo=True,
                    **q_data,
                )
                db.add(quiz)
            await db.commit()
            print(f"[SEED] Se insertaron {len(DEFAULT_QUIZZES)} microquices globales por defecto con éxito.")
        else:
            print(f"[SEED] Base de datos ya cuenta con {len(existing)} microquices globales.")
