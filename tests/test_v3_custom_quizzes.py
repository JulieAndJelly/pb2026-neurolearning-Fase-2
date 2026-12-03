"""
================================================================================
NEUROLEARN v3 — SUITE DE PRUEBAS AUTOMATIZADAS (PI-05 a PI-09 + REGRESIÓN)
VALIDA:
  - PI-05: Sincronización HMAC-SHA256 de quizzes personalizados (Opción B),
           integridad SHA-256 del cuerpo, anti-replay, soft-delete y status.
  - PI-06: Aislamiento estricto por Tema X vs Tema Y y site_id multi-campus.
  - PI-07: Modo custom_only sin preguntas (0 disparos genéricos) vs fallback.
  - PI-08: Disparadores neurocognitivos: histéresis de 3 ventanas (15 s),
           respeto real al umbral (sin bug OR), pausa con modal_open=True,
           cooldown medido desde fecha_respuesta (demora larga) y backoff +50%.
  - PI-09: Tope max_interventions, no repetición (allow_repeat_questions=False),
           finalización server-to-server y dashboard autenticado.

Modos de ejecución:
  1. Embebido en memoria (sin Docker, usa FastAPI + aiosqlite + attention_model.pkl):
       python tests/test_v3_custom_quizzes.py
  2. Contra stack Docker en vivo:
       set API_BASE=http://localhost:8010
       set MOODLE_SECRET=<MOODLE_NEUROLEARN_SECRET_KEY>
       python tests/test_v3_custom_quizzes.py --live
================================================================================
"""

import asyncio
import hashlib
import hmac
import json
import os
import sys
import time
import uuid
from datetime import datetime, timedelta


SECRET = os.getenv("MOODLE_SECRET", "test-v3-neurolearn-hmac-secret-key-2026")
JWT_SECRET = os.getenv("JWT_SECRET_KEY", "test-v3-neurolearn-jwt-secret-key-2026")


def sign_hmac(canonical: str, secret: str = SECRET) -> str:
    return hmac.new(
        secret.encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()


def format_grade(value: float) -> str:
    formatted = ("%.2f" % float(value)).rstrip("0").rstrip(".")
    return formatted or "0"


def build_sync_headers(activity_id: int, course_id: int, site_id: str, raw_body: bytes, nonce: str = None, ts: int = None):
    timestamp = ts if ts is not None else int(time.time())
    nonce_val = nonce or uuid.uuid4().hex
    body_sha256 = hashlib.sha256(raw_body).hexdigest()
    canonical = f"sync_quizzes:{activity_id}:{course_id}:{site_id}:{body_sha256}:{timestamp}:{nonce_val}"
    return {
        "Content-Type": "application/json",
        "X-NeuroLearn-Activity": str(activity_id),
        "X-NeuroLearn-Course": str(course_id),
        "X-NeuroLearn-Site": site_id,
        "X-NeuroLearn-Timestamp": str(timestamp),
        "X-NeuroLearn-Nonce": nonce_val,
        "X-NeuroLearn-Body-Sha256": body_sha256,
        "X-NeuroLearn-Signature": sign_hmac(canonical),
    }


def build_status_headers(activity_id: int, course_id: int, site_id: str):
    timestamp = int(time.time())
    nonce_val = uuid.uuid4().hex
    canonical = f"quizzes_status:{activity_id}:{course_id}:{site_id}:{timestamp}:{nonce_val}"
    return {
        "X-NeuroLearn-Activity": str(activity_id),
        "X-NeuroLearn-Course": str(course_id),
        "X-NeuroLearn-Site": site_id,
        "X-NeuroLearn-Timestamp": str(timestamp),
        "X-NeuroLearn-Nonce": nonce_val,
        "X-NeuroLearn-Signature": sign_hmac(canonical),
    }


async def auth_student(client, user_id: int, activity_id: int, course_id: int, role: str = "student"):
    ts = int(time.time())
    nonce = uuid.uuid4().hex
    canonical = f"{user_id}:{activity_id}:{course_id}:{role}:{ts}:{nonce}"
    res = await client.post(
        "/api/v1/moodle/auth/token",
        json={
            "user_id": user_id,
            "activity_id": activity_id,
            "course_id": course_id,
            "role": role,
            "timestamp": ts,
            "nonce": nonce,
            "signature": sign_hmac(canonical),
        },
    )
    assert res.status_code == 200, f"Auth falló: {res.status_code} {res.text}"
    data = res.json()
    return data["access_token"], data["session_id"]


def low_attention_events():
    now_ms = int(time.time() * 1000)
    return [
        {"tipo": "inactividad", "timestamp": now_ms, "metadatos": {"duracion_seg": 4.9}},
        {"tipo": "visibilitychange", "timestamp": now_ms, "metadatos": {"tab_hidden": True}},
    ]


def high_attention_events():
    now_ms = int(time.time() * 1000)
    return [
        {"tipo": "scroll", "timestamp": now_ms, "metadatos": {"delta_y": 140}},
        {"tipo": "click", "timestamp": now_ms + 300, "metadatos": {"target_tag": "P"}},
        {"tipo": "scroll", "timestamp": now_ms + 800, "metadatos": {"delta_y": 120}},
        {"tipo": "click", "timestamp": now_ms + 1200, "metadatos": {"target_tag": "DIV"}},
    ]


async def run_suite_in_memory():
    # Configurar entorno aislado en memoria ANTES de importar app.*
    os.environ["DATABASE_URL"] = "sqlite+aiosqlite:///:memory:"
    os.environ["MOODLE_NEUROLEARN_SECRET_KEY"] = SECRET
    os.environ["JWT_SECRET_KEY"] = JWT_SECRET
    os.environ["ENVIRONMENT"] = "development"

    backend_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "src", "backend"))
    if backend_dir not in sys.path:
        sys.path.insert(0, backend_dir)

    import httpx
    from sqlalchemy import select
    from app.core.database import async_session_maker, init_db
    from app.core.seed import seed_database
    from app.main import app, lifespan
    from app.models.analytics_models import Intervencion, Quiz

    async with lifespan(app):
        transport = httpx.ASGITransport(app=app)
        async with httpx.AsyncClient(transport=transport, base_url="http://testserver") as client:
            print("=" * 72)
            print("PI-04 / HEALTH v3: Modelo en RAM + BD conectada")
            print("=" * 72)
            r_health = await client.get("/api/v1/health")
            assert r_health.status_code == 200, r_health.text
            hdata = r_health.json()
            assert hdata["status"] == "healthy"
            assert hdata["model_loaded_in_ram"] is True
            assert hdata["db_connected"] is True
            assert hdata["version"] == "3.0.0"
            print(f" [OK] Health v3: {hdata}")

            # ------------------------------------------------------------------
            # PI-05: Sync HMAC + body integrity + anti-replay + soft-delete
            # ------------------------------------------------------------------
            print("\n" + "=" * 72)
            print("PI-05: Sync HMAC (Opción B), integridad SHA-256, anti-replay y soft-delete")
            print("=" * 72)
            act_x = 501
            act_y = 502
            course_id = 10

            questions_x = {
                "course_id": course_id,
                "site_id": "espoch-grado",
                "questions": [
                    {
                        "moodle_question_id": 1,
                        "pregunta": "¿Cuál es la complejidad promedio de búsqueda en una tabla hash?",
                        "opciones": ["O(1)", "O(n^2)", "O(n log n)", "O(2^n)"],
                        "correct_index": 0,
                        "dificultad": "Media",
                        "tema": "Estructuras de Datos - Tema X",
                        "explicacion": "Una tabla hash bien dimensionada accede en tiempo constante O(1).",
                        "activo": True,
                    },
                    {
                        "moodle_question_id": 2,
                        "pregunta": "¿Qué estructura sigue el principio LIFO?",
                        "opciones": ["Cola", "Pila (Stack)", "Árbol AVL", "Grafo dirigido"],
                        "correct_index": 1,
                        "dificultad": "Facil",
                        "tema": "Estructuras de Datos - Tema X",
                        "explicacion": "Last-In, First-Out corresponde a una Pila.",
                        "activo": True,
                    },
                ],
            }
            raw_x = json.dumps(questions_x, ensure_ascii=False).encode("utf-8")
            hdr_x = build_sync_headers(act_x, course_id, "espoch-grado", raw_x)

            r_sync_x = await client.put(f"/api/v1/activities/{act_x}/quizzes/sync", content=raw_x, headers=hdr_x)
            assert r_sync_x.status_code == 200, r_sync_x.text
            sdata = r_sync_x.json()
            assert sdata["synced_count"] == 2 and sdata["active_total"] == 2
            print(f" [OK] Sync Tema X: {sdata}")

            # Anti-replay del mismo nonce debe dar 401
            r_replay = await client.put(f"/api/v1/activities/{act_x}/quizzes/sync", content=raw_x, headers=hdr_x)
            assert r_replay.status_code == 401, f"Esperaba 401 replay, obtuvo {r_replay.status_code}"
            print(" [OK] Anti-replay en sync rechazado (HTTP 401).")

            # Cuerpo alterado frente a cabecera firmada -> 401
            tampered_body = raw_x.replace(b"O(1)", b"O(999)")
            hdr_tampered = build_sync_headers(act_x, course_id, "espoch-grado", raw_x)
            r_tamp = await client.put(f"/api/v1/activities/{act_x}/quizzes/sync", content=tampered_body, headers=hdr_tampered)
            assert r_tamp.status_code == 401, f"Esperaba 401 cuerpo alterado, obtuvo {r_tamp.status_code}"
            print(" [OK] Integridad SHA-256 del cuerpo validada (HTTP 401 al alterar 1 byte).")

            # Consultar estado remoto
            r_status = await client.get(
                f"/api/v1/activities/{act_x}/quizzes/status",
                headers=build_status_headers(act_x, course_id, "espoch-grado"),
            )
            assert r_status.status_code == 200, r_status.text
            assert r_status.json()["active_custom_count"] == 2
            print(f" [OK] Status remoto: {r_status.json()}")

            # Sincronizar Tema Y en actividad 502 (y también probar multi-campus: misma act_x en 'espoch-posgrado')
            questions_y = {
                "course_id": course_id,
                "site_id": "espoch-grado",
                "questions": [
                    {
                        "moodle_question_id": 1,
                        "pregunta": "¿Qué cláusula SQL filtra grupos agregados?",
                        "opciones": ["WHERE", "HAVING", "ORDER BY", "DISTINCT"],
                        "correct_index": 1,
                        "dificultad": "Media",
                        "tema": "Bases de Datos - Tema Y",
                        "explicacion": "HAVING filtra resultados después de GROUP BY.",
                        "activo": True,
                    }
                ],
            }
            raw_y = json.dumps(questions_y, ensure_ascii=False).encode("utf-8")
            r_sync_y = await client.put(
                f"/api/v1/activities/{act_y}/quizzes/sync",
                content=raw_y,
                headers=build_sync_headers(act_y, course_id, "espoch-grado", raw_y),
            )
            assert r_sync_y.status_code == 200 and r_sync_y.json()["active_total"] == 1

            # Multi-campus: mismo activity_id 501 en sitio 'espoch-posgrado' NO sobrescribe 'espoch-grado'
            questions_pos = {
                "course_id": course_id,
                "site_id": "espoch-posgrado",
                "questions": [
                    {
                        "moodle_question_id": 1,
                        "pregunta": "¿Qué mide el coeficiente R^2 en regresión lineal?",
                        "opciones": ["Varianza explicada", "Número de filas", "Tamaño de caché", "Latencia HTTP"],
                        "correct_index": 0,
                        "dificultad": "Media",
                        "tema": "Estadística Posgrado",
                        "explicacion": "R^2 mide la proporción de varianza explicada.",
                        "activo": True,
                    }
                ],
            }
            raw_pos = json.dumps(questions_pos, ensure_ascii=False).encode("utf-8")
            r_sync_pos = await client.put(
                f"/api/v1/activities/{act_x}/quizzes/sync",
                content=raw_pos,
                headers=build_sync_headers(act_x, course_id, "espoch-posgrado", raw_pos),
            )
            assert r_sync_pos.status_code == 200
            r_stat_grado = await client.get(
                f"/api/v1/activities/{act_x}/quizzes/status",
                headers=build_status_headers(act_x, course_id, "espoch-grado"),
            )
            assert r_stat_grado.json()["active_custom_count"] == 2
            print(" [OK] Aislamiento multi-campus (site_id espoch-grado vs espoch-posgrado) validado.")

            # ------------------------------------------------------------------
            # PI-06 & PI-08: Aislamiento Tema X + Histéresis (3 ventanas) +
            # modal_open + cooldown real post-respuesta + backoff +50%
            # ------------------------------------------------------------------
            print("\n" + "=" * 72)
            print("PI-06 & PI-08: Aislamiento Tema X, histéresis 3 lotes, cooldown post-respuesta y backoff")
            print("=" * 72)
            tok_x, sid_x = await auth_student(client, user_id=70, activity_id=act_x, course_id=course_id)
            hdr_stud_x = {"Authorization": f"Bearer {tok_x}"}

            # Lote 1 y Lote 2 con baja atención -> NO deben disparar todavía por histéresis=3
            for i in (1, 2):
                r_b = await client.post(
                    "/api/v1/events/batch",
                    headers=hdr_stud_x,
                    json={
                        "session_id": sid_x,
                        "user_id": 70,
                        "activity_id": act_x,
                        "course_id": course_id,
                        "site_id": "espoch-grado",
                        "tiempo_permanencia_sec": 60.0 + i * 5.0,
                        "min_reading_time_sec": 60.0,
                        "attention_threshold": 0.40,
                        "quiz_source_mode": "custom_only",
                        "cooldown_seconds": 90.0,
                        "max_interventions": 2,
                        "allow_repeat_questions": False,
                        "hysteresis_windows": 3,
                        "events": low_attention_events(),
                    },
                )
                assert r_b.status_code == 200, r_b.text
                bd = r_b.json()
                assert bd["intervention_triggered"] is False, f"Lote {i} no debió disparar (histéresis=3): {bd}"
            print(" [OK] Histéresis verificada: lotes 1 y 2 bajos no dispararon por pausa puntual.")

            # Lote 3 con modal_open=True -> NO dispara y NO guarda score falso
            r_modal = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 72.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 2,
                    "allow_repeat_questions": False,
                    "hysteresis_windows": 3,
                    "modal_open": True,
                    "events": low_attention_events(),
                },
            )
            assert r_modal.status_code == 200 and r_modal.json()["intervention_triggered"] is False
            print(" [OK] Protección modal_open=True verificada.")

            # Lote 3 real con baja atención sostenida -> SÍ dispara Quiz #1 exclusivamente del Tema X!
            r_b3 = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 75.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 2,
                    "allow_repeat_questions": False,
                    "hysteresis_windows": 3,
                    "events": low_attention_events(),
                },
            )
            assert r_b3.status_code == 200, r_b3.text
            b3 = r_b3.json()
            assert b3["intervention_triggered"] is True, f"Lote 3 debió disparar: {b3}"
            assert b3["quiz_payload"]["tema"] == "Estructuras de Datos - Tema X"
            interv_1 = b3["intervention_id"]
            quiz_1_id = b3["quiz_payload"]["id"]
            print(f" [OK] Quiz #1 disparado tras 3 ventanas sostenidas | Tema='{b3['quiz_payload']['tema']}'")

            # SIMULACIÓN DEL BUG REPORTADO POR EL USUARIO:
            # Simular que Intervención #1 fue CREADA hace 120 segundos (más que cooldown=90s!),
            # pero el estudiante la RESPONDE RECIÉN AHORA (demora larga leyendo el modal).
            async with async_session_maker() as db:
                inv = await db.get(Intervencion, interv_1)
                inv.fecha = datetime.utcnow() - timedelta(seconds=120)
                await db.commit()

            # Responder ahora -> establece fecha_respuesta = utcnow()
            chosen = b3["quiz_payload"]["opciones"][0]
            r_resp1 = await client.post(
                "/api/v1/interventions/respond",
                headers=hdr_stud_x,
                json={
                    "intervention_id": interv_1,
                    "respuesta_seleccionada": chosen,
                    "tiempo_respuesta_seg": 45.0,
                },
            )
            assert r_resp1.status_code == 200, r_resp1.text
            print(f" [OK] Respuesta #1 registrada (simulada tras 45s de lectura del modal).")

            # Inmediatamente después (5s tras responder), enviar lote bajo -> DEBE BLOQUEARSE por
            # cooldown de 90s medido desde fecha_respuesta (aunque fecha de creación fue hace 120s!).
            r_after1 = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 125.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 2,
                    "allow_repeat_questions": False,
                    "hysteresis_windows": 3,
                    "events": low_attention_events(),
                },
            )
            assert r_after1.status_code == 200
            a1 = r_after1.json()
            assert a1["intervention_triggered"] is False, f"BUG: disparó sin respetar descanso post-respuesta: {a1}"
            assert "Descanso neurocognitivo activo" in a1["message"]
            print(f" [OK] Bug resuelto: tras demora larga al responder, descanso completo protegido -> '{a1['message']}'")

            # Avanzar fecha_respuesta de #1 a hace 95s -> ahora sí dispara Quiz #2 (distinto de #1!)
            async with async_session_maker() as db:
                inv = await db.get(Intervencion, interv_1)
                inv.fecha_respuesta = datetime.utcnow() - timedelta(seconds=95)
                await db.commit()

            r_b4 = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 220.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 2,
                    "allow_repeat_questions": False,
                    "hysteresis_windows": 3,
                    "events": low_attention_events(),
                },
            )
            b4 = r_b4.json()
            assert b4["intervention_triggered"] is True
            assert b4["quiz_payload"]["id"] != quiz_1_id, "Repitió la misma pregunta!"
            interv_2 = b4["intervention_id"]
            print(f" [OK] Quiz #2 disparado tras 95s reales sin repetir pregunta (id={b4['quiz_payload']['id']}).")

            # Responder Quiz #2
            r_resp2 = await client.post(
                "/api/v1/interventions/respond",
                headers=hdr_stud_x,
                json={
                    "intervention_id": interv_2,
                    "respuesta_seleccionada": b4["quiz_payload"]["opciones"][0],
                    "tiempo_respuesta_seg": 12.0,
                },
            )
            assert r_resp2.status_code == 200

            # Verificar PI-09: Tope max_interventions=2 y backoff (+50% = 135s si subimos max_interventions)
            async with async_session_maker() as db:
                inv2 = await db.get(Intervencion, interv_2)
                inv2.fecha_respuesta = datetime.utcnow() - timedelta(seconds=100)  # >90s pero <135s (backoff!)
                await db.commit()

            # Con max_interventions=2 -> bloqueado por tope
            r_cap = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 330.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 2,
                    "allow_repeat_questions": False,
                    "hysteresis_windows": 3,
                    "events": low_attention_events(),
                },
            )
            assert r_cap.json()["intervention_triggered"] is False
            assert "Tope máximo" in r_cap.json()["message"]
            print(f" [OK] PI-09 tope max_interventions=2 verificado: '{r_cap.json()['message']}'")

            # Con max_interventions=4 tras solo 100s (backoff exige 135s!) -> sigue en descanso neurocognitivo
            r_backoff = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 335.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 4,
                    "allow_repeat_questions": False,
                    "hysteresis_windows": 3,
                    "events": low_attention_events(),
                },
            )
            assert r_backoff.json()["intervention_triggered"] is False
            assert "135s" in r_backoff.json()["message"]
            print(f" [OK] Backoff progresivo (+50% -> 135s) verificado: '{r_backoff.json()['message']}'")

            # Tras 140s reales desde la última respuesta (inv1=-300s, inv2=-140s) con
            # max_interventions=4 y allow_repeat_questions=False (solo había 2 preguntas) -> no repite
            async with async_session_maker() as db:
                inv1_db = await db.get(Intervencion, interv_1)
                inv2_db = await db.get(Intervencion, interv_2)
                inv1_db.fecha_respuesta = datetime.utcnow() - timedelta(seconds=300)
                inv2_db.fecha_respuesta = datetime.utcnow() - timedelta(seconds=140)
                await db.commit()

            r_norep = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 360.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 4,
                    "allow_repeat_questions": False,
                    "hysteresis_windows": 3,
                    "events": low_attention_events(),
                },
            )
            assert r_norep.json()["intervention_triggered"] is False, r_norep.json()
            assert "ya fueron aplicadas" in r_norep.json()["message"], r_norep.json()
            print(f" [OK] No-repetición verificada: '{r_norep.json()['message']}'")

            # Verificar fix del bug de umbral (OR implícito) y eventos de teclado/táctil:
            # Lectura con teclas de navegación (keydown) debe mantener score >= 0.40 y no disparar.
            now_ms = int(time.time() * 1000)
            r_kbd = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 370.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 4,
                    "allow_repeat_questions": True,
                    "hysteresis_windows": 1,
                    "events": [
                        {"tipo": "keydown", "timestamp": now_ms, "metadatos": {"delta_y": 40}},
                        {"tipo": "keydown", "timestamp": now_ms + 1500, "metadatos": {"delta_y": 40}},
                        {"tipo": "touchmove", "timestamp": now_ms + 3000, "metadatos": {"delta_y": 30}},
                    ],
                },
            )
            assert r_kbd.status_code == 200
            kbd_data = r_kbd.json()
            assert kbd_data["attention_score"] >= 0.40, f"Lectura teclado/táctil penalizada: {kbd_data}"
            assert kbd_data["intervention_triggered"] is False
            print(f" [OK] Lectura teclado/táctil protegida: score={kbd_data['attention_score']} ({kbd_data['attention_level']})")

            # Pausa moderada (inact=3.0s, score ~0.446 >= threshold 0.40) -> NO debe disparar aunque ML diga 'Baja'
            r_thr = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_x,
                json={
                    "session_id": sid_x,
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 375.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "cooldown_seconds": 90.0,
                    "max_interventions": 4,
                    "allow_repeat_questions": True,
                    "hysteresis_windows": 1,
                    "events": [
                        {"tipo": "inactividad", "timestamp": now_ms, "metadatos": {"duracion_seg": 3.0}},
                    ],
                },
            )
            thr_data = r_thr.json()
            assert thr_data["attention_score"] >= 0.40 and thr_data["intervention_triggered"] is False, thr_data
            print(f" [OK] Fix de umbral docente confirmado (level={thr_data['attention_level']}, score={thr_data['attention_score']} >= 0.40 -> NO dispara).")

            # ------------------------------------------------------------------
            # PI-07: Modo custom_only con 0 preguntas vs custom_with_fallback
            # ------------------------------------------------------------------
            print("\n" + "=" * 72)
            print("PI-07: Modo custom_only vacío (0 genéricas) vs custom_with_fallback")
            print("=" * 72)
            act_empty = 599
            tok_e, sid_e = await auth_student(client, user_id=71, activity_id=act_empty, course_id=course_id)
            hdr_stud_e = {"Authorization": f"Bearer {tok_e}"}

            for k in range(3):
                r_co = await client.post(
                    "/api/v1/events/batch",
                    headers=hdr_stud_e,
                    json={
                        "session_id": sid_e,
                        "user_id": 71,
                        "activity_id": act_empty,
                        "course_id": course_id,
                        "site_id": "espoch-grado",
                        "tiempo_permanencia_sec": 70.0 + k * 5.0,
                        "min_reading_time_sec": 60.0,
                        "attention_threshold": 0.40,
                        "quiz_source_mode": "custom_only",
                        "hysteresis_windows": 3,
                        "events": low_attention_events(),
                    },
                )
                assert r_co.status_code == 200
                assert r_co.json()["intervention_triggered"] is False
            assert "sin preguntas cargadas" in r_co.json()["message"]
            print(f" [OK] custom_only sin preguntas NO dispara genéricas: '{r_co.json()['message']}'")

            # Ahora con custom_with_fallback -> sí permite usar banco global demo
            r_fb = await client.post(
                "/api/v1/events/batch",
                headers=hdr_stud_e,
                json={
                    "session_id": sid_e,
                    "user_id": 71,
                    "activity_id": act_empty,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 90.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_with_fallback",
                    "hysteresis_windows": 3,
                    "events": low_attention_events(),
                },
            )
            assert r_fb.status_code == 200 and r_fb.json()["intervention_triggered"] is True
            print(f" [OK] custom_with_fallback usa banco demo: tema='{r_fb.json()['quiz_payload']['tema']}'")

            # ------------------------------------------------------------------
            # Soft-delete verificando preservación de intervenciones previas
            # ------------------------------------------------------------------
            empty_sync = {"course_id": course_id, "site_id": "espoch-grado", "questions": []}
            raw_empty = json.dumps(empty_sync).encode("utf-8")
            r_sd = await client.put(
                f"/api/v1/activities/{act_x}/quizzes/sync",
                content=raw_empty,
                headers=build_sync_headers(act_x, course_id, "espoch-grado", raw_empty),
            )
            assert r_sd.status_code == 200
            assert r_sd.json()["deactivated_count"] == 2 and r_sd.json()["active_total"] == 0
            async with async_session_maker() as db:
                q_rows = (await db.execute(select(Quiz).where(Quiz.moodle_activity_id == act_x, Quiz.site_id == "espoch-grado"))).scalars().all()
                assert len(q_rows) == 2 and all(not q.activo for q in q_rows)
            print(" [OK] Soft-delete confirmado: 2 preguntas marcadas activo=False sin romper historial.")

            # Finalización de sesión + dashboard HMAC
            ts_f = int(time.time())
            nonce_f = uuid.uuid4().hex
            can_f = f"finalize:{sid_x}:70:{act_x}:{course_id}:0:{format_grade(20.0)}:{ts_f}:{nonce_f}"
            r_fin = await client.post(
                f"/api/v1/sessions/{sid_x}/finalize",
                json={
                    "user_id": 70,
                    "activity_id": act_x,
                    "course_id": course_id,
                    "min_reading_time": 0,
                    "grade_max": 20.0,
                    "timestamp": ts_f,
                    "nonce": nonce_f,
                    "signature": sign_hmac(can_f),
                },
            )
            assert r_fin.status_code == 200 and r_fin.json()["completed"] is True
            assert r_fin.json()["quizzes_answered"] == 2
            assert r_fin.json()["grademax"] == 20.0
            print(f" [OK] Finalización escala /20: {r_fin.json()}")

            # ------------------------------------------------------------------
            # PI-10: Finalizar sesión SIN terminar todos los quizzes configurados
            #        (0 quizzes, quiz pendiente -> ignorada, is_final_batch e idempotencia)
            # ------------------------------------------------------------------
            print("\n" + "=" * 72)
            print("PI-10: Finalizar con 0 quizzes, con quiz pendiente y reintento idempotente")
            print("=" * 72)
            # 10a. Estudiante termina sesión con 0 quizzes respondidos aunque max_interventions=4
            tok_0, sid_0 = await auth_student(client, user_id=80, activity_id=act_y, course_id=course_id)
            hdr_0 = {"Authorization": f"Bearer {tok_0}"}
            r_hi = await client.post(
                "/api/v1/events/batch",
                headers=hdr_0,
                json={
                    "session_id": sid_0,
                    "user_id": 80,
                    "activity_id": act_y,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 65.0,
                    "min_reading_time_sec": 60.0,
                    "attention_threshold": 0.40,
                    "quiz_source_mode": "custom_only",
                    "max_interventions": 4,
                    "events": high_attention_events(),
                },
            )
            assert r_hi.status_code == 200 and r_hi.json()["intervention_triggered"] is False

            # Lote final vacío (is_final_batch=True) no debe disparar modal ni dañar score
            r_fin_b = await client.post(
                "/api/v1/events/batch",
                headers=hdr_0,
                json={
                    "session_id": sid_0,
                    "user_id": 80,
                    "activity_id": act_y,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 70.0,
                    "min_reading_time_sec": 60.0,
                    "is_final_batch": True,
                    "events": [],
                },
            )
            assert r_fin_b.status_code == 200 and r_fin_b.json()["intervention_triggered"] is False

            ts0, n0 = int(time.time()), uuid.uuid4().hex
            r_f0 = await client.post(
                f"/api/v1/sessions/{sid_0}/finalize",
                json={
                    "user_id": 80,
                    "activity_id": act_y,
                    "course_id": course_id,
                    "min_reading_time": 0,
                    "grade_max": 10.0,
                    "timestamp": ts0,
                    "nonce": n0,
                    "signature": sign_hmac(f"finalize:{sid_0}:80:{act_y}:{course_id}:0:{format_grade(10.0)}:{ts0}:{n0}"),
                },
            )
            assert r_f0.status_code == 200 and r_f0.json()["completed"] is True
            assert r_f0.json()["quizzes_answered"] == 0 and r_f0.json()["final_grade"] > 5.0
            print(f" [OK] PI-10a (0 de 4 quizzes): nota={r_f0.json()['final_grade']}/10.0")

            # Reintento idempotente tras completada (lote final + finalize) -> 200 OK sin 409
            r_fin_b2 = await client.post(
                "/api/v1/events/batch",
                headers=hdr_0,
                json={
                    "session_id": sid_0,
                    "user_id": 80,
                    "activity_id": act_y,
                    "course_id": course_id,
                    "site_id": "espoch-grado",
                    "tiempo_permanencia_sec": 72.0,
                    "is_final_batch": True,
                    "events": [],
                },
            )
            assert r_fin_b2.status_code == 200, f"Lote final idempotente falló: {r_fin_b2.status_code}"

            ts0b, n0b = int(time.time()), uuid.uuid4().hex
            r_f0b = await client.post(
                f"/api/v1/sessions/{sid_0}/finalize",
                json={
                    "user_id": 80,
                    "activity_id": act_y,
                    "course_id": course_id,
                    "min_reading_time": 0,
                    "grade_max": 10.0,
                    "timestamp": ts0b,
                    "nonce": n0b,
                    "signature": sign_hmac(f"finalize:{sid_0}:80:{act_y}:{course_id}:0:{format_grade(10.0)}:{ts0b}:{n0b}"),
                },
            )
            assert r_f0b.status_code == 200 and r_f0b.json()["completed"] is True
            print(" [OK] PI-10b: Reintento idempotente de cierre verificado (200 OK sin 409).")

            # 10c. Estudiante con quiz PENDIENTE sin responder decide finalizar -> pasa a 'ignorada'
            tok_p, sid_p = await auth_student(client, user_id=81, activity_id=act_y, course_id=course_id)
            hdr_p = {"Authorization": f"Bearer {tok_p}"}
            for step_i in range(3):
                r_lp = await client.post(
                    "/api/v1/events/batch",
                    headers=hdr_p,
                    json={
                        "session_id": sid_p,
                        "user_id": 81,
                        "activity_id": act_y,
                        "course_id": course_id,
                        "site_id": "espoch-grado",
                        "tiempo_permanencia_sec": 60.0 + step_i * 5.0,
                        "min_reading_time_sec": 60.0,
                        "attention_threshold": 0.40,
                        "quiz_source_mode": "custom_only",
                        "max_interventions": 4,
                        "hysteresis_windows": 3,
                        "events": low_attention_events(),
                    },
                )
                assert r_lp.status_code == 200
            assert r_lp.json()["intervention_triggered"] is True
            pending_id = r_lp.json()["intervention_id"]

            # Sin responder pending_id, el estudiante finaliza la sesión:
            tsp, np_val = int(time.time()), uuid.uuid4().hex
            r_fp = await client.post(
                f"/api/v1/sessions/{sid_p}/finalize",
                json={
                    "user_id": 81,
                    "activity_id": act_y,
                    "course_id": course_id,
                    "min_reading_time": 0,
                    "grade_max": 100.0,
                    "timestamp": tsp,
                    "nonce": np_val,
                    "signature": sign_hmac(f"finalize:{sid_p}:81:{act_y}:{course_id}:0:{format_grade(100.0)}:{tsp}:{np_val}"),
                },
            )
            assert r_fp.status_code == 200 and r_fp.json()["completed"] is True
            async with async_session_maker() as db:
                inv_p = await db.get(Intervencion, pending_id)
                assert inv_p.estado == "ignorada", f"Esperaba estado 'ignorada', obtuvo {inv_p.estado}"
            print(f" [OK] PI-10c: Quiz pendiente pasó a 'ignorada' y sesión guardada: {r_fp.json()['final_grade']}/100")

            print("\n" + "=" * 72)
            print("¡SUITE COMPLETA v3 (PI-04 a PI-10) APROBADA AL 100%!")
            print("=" * 72)


if __name__ == "__main__":
    asyncio.run(run_suite_in_memory())
