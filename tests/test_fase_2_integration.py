"""
================================================================================
NEUROLEARN - PROTOCOLO DE PRUEBAS DE INTEGRACIÓN (FASE 2 MOODLE)
VALIDACIÓN AUTOMATIZADA: PI-01, PI-02, PI-03, PI-04
================================================================================

Requisitos:
    pip install requests
    Stack Docker levantado (Moodle + FastAPI + PostgreSQL de analítica).

Variables de entorno:
    API_BASE       URL pública de FastAPI (por defecto http://localhost:8010)
    MOODLE_SECRET  Igual a MOODLE_NEUROLEARN_SECRET_KEY del .env

La suite firma HMAC exactamente igual que el plugin PHP real y valida también
el anti-replay persistente, la finalización server-to-server y el dashboard
analítico autenticado.
================================================================================
"""

import hashlib
import hmac
import os
import sys
import time
import uuid

import requests

API_BASE = os.getenv("API_BASE", "http://localhost:8010").rstrip("/")
MOODLE_SECRET = os.getenv("MOODLE_SECRET", "")

if not MOODLE_SECRET:
    print("[ERROR] Defina MOODLE_SECRET (debe coincidir con MOODLE_NEUROLEARN_SECRET_KEY).")
    sys.exit(1)


def sign(canonical: str) -> str:
    return hmac.new(
        MOODLE_SECRET.encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()


def format_grade(value: float) -> str:
    formatted = ("%.2f" % float(value)).rstrip("0").rstrip(".")
    return formatted or "0"


def run_pi_02_auth_handshake():
    """
    PI-02: Handshake HMAC-SHA256 + JWT + anti-replay.
    """
    print("\n" + "=" * 70)
    print("EJECUTANDO PRUEBA PI-02: Handshake Criptográfico Moodle <-> FastAPI")
    print("=" * 70)

    user_id = 42
    activity_id = 101
    course_id = 7
    role = "student"
    timestamp = int(time.time())
    nonce = uuid.uuid4().hex

    canonical = f"{user_id}:{activity_id}:{course_id}:{role}:{timestamp}:{nonce}"
    signature = sign(canonical)

    payload_valid = {
        "user_id": user_id,
        "activity_id": activity_id,
        "course_id": course_id,
        "role": role,
        "timestamp": timestamp,
        "nonce": nonce,
        "signature": signature,
    }

    t0 = time.perf_counter()
    res = requests.post(f"{API_BASE}/api/v1/moodle/auth/token", json=payload_valid, timeout=15)
    lat_ms = (time.perf_counter() - t0) * 1000

    assert res.status_code == 200, f"Fallo en handshake legítimo: {res.status_code} - {res.text}"
    data = res.json()
    assert "access_token" in data, "No se recibió access_token"
    assert data["session_id"] > 0, "session_id inválido"
    assert data["expires_in"] == 7200, "Expiración incorrecta"

    token = data["access_token"]
    session_id = data["session_id"]
    print(f" [OK] Handshake legítimo exitoso en {lat_ms:.2f} ms.")
    print(f"      Session ID asignado: {session_id} | Token: {token[:25]}...")

    # Anti-replay: el mismo payload (mismo nonce) debe ser rechazado.
    res_replay = requests.post(f"{API_BASE}/api/v1/moodle/auth/token", json=payload_valid, timeout=15)
    assert res_replay.status_code == 401, (
        f"Reutilización de nonce no fue rechazada: {res_replay.status_code}"
    )
    print(" [OK] Reutilización de nonce rechazada (HTTP 401).")

    # Firma alterada.
    payload_tampered = payload_valid.copy()
    payload_tampered["nonce"] = uuid.uuid4().hex
    payload_tampered["signature"] = "tampered_invalid_signature_hex_1234567890"
    res_tampered = requests.post(
        f"{API_BASE}/api/v1/moodle/auth/token", json=payload_tampered, timeout=15
    )
    assert res_tampered.status_code == 401, (
        f"Firma alterada no fue rechazada: {res_tampered.status_code}"
    )
    print(" [OK] Rechazo exitoso de firma alterada (HTTP 401).")

    # Timestamp expirado (firma válida pero fuera de ventana).
    expired_timestamp = timestamp - 3600
    expired_nonce = uuid.uuid4().hex
    expired_canonical = (
        f"{user_id}:{activity_id}:{course_id}:{role}:{expired_timestamp}:{expired_nonce}"
    )
    payload_expired = {
        "user_id": user_id,
        "activity_id": activity_id,
        "course_id": course_id,
        "role": role,
        "timestamp": expired_timestamp,
        "nonce": expired_nonce,
        "signature": sign(expired_canonical),
    }
    res_exp = requests.post(
        f"{API_BASE}/api/v1/moodle/auth/token", json=payload_expired, timeout=15
    )
    assert res_exp.status_code == 401, (
        f"Timestamp expirado no fue rechazado: {res_exp.status_code}"
    )
    print(" [OK] Protección contra timestamp expirado verificada (HTTP 401).")

    return token, session_id, user_id, activity_id, course_id


def run_pi_01_event_batch_ingest(token, session_id, user_id, activity_id, course_id):
    """
    PI-01: Ingesta de 3 lotes de 5 s con inferencia ML.
    """
    print("\n" + "=" * 70)
    print("EJECUTANDO PRUEBA PI-01: Ingesta en Lotes AMD Tracker (15s = 3 Batches)")
    print("=" * 70)

    headers = {
        "Authorization": f"Bearer {token}",
        "Content-Type": "application/json",
    }

    batches = [
        {
            "window_duration_sec": 5.0,
            "tiempo_permanencia_sec": 5.0,
            "events": [
                {"tipo": "scroll", "timestamp": int(time.time() * 1000), "metadatos": {"delta_y": 120}},
                {"tipo": "mousemove", "timestamp": int(time.time() * 1000), "metadatos": {}},
                {"tipo": "scroll", "timestamp": int(time.time() * 1000), "metadatos": {"delta_y": 80}},
                {"tipo": "click", "timestamp": int(time.time() * 1000), "metadatos": {"x": 250, "y": 400}},
            ],
        },
        {
            "window_duration_sec": 5.0,
            "tiempo_permanencia_sec": 10.0,
            "events": [
                {"tipo": "scroll", "timestamp": int(time.time() * 1000), "metadatos": {"delta_y": 45}},
                {"tipo": "mousemove", "timestamp": int(time.time() * 1000), "metadatos": {}},
            ],
        },
        {
            "window_duration_sec": 5.0,
            "tiempo_permanencia_sec": 15.0,
            "events": [
                {"tipo": "inactividad", "timestamp": int(time.time() * 1000), "metadatos": {"duracion_seg": 4.8}},
                {"tipo": "visibilitychange", "timestamp": int(time.time() * 1000), "metadatos": {"tab_hidden": True}},
            ],
        },
    ]

    last_data = None
    for index, batch in enumerate(batches, start=1):
        payload = {
            "session_id": session_id,
            "user_id": user_id,
            "activity_id": activity_id,
            "course_id": course_id,
            "min_reading_time_sec": 0,
            "attention_threshold": 0.40,
            **batch,
        }

        t0 = time.perf_counter()
        response = requests.post(
            f"{API_BASE}/api/v1/events/batch", json=payload, headers=headers, timeout=15
        )
        latency = (time.perf_counter() - t0) * 1000
        assert response.status_code == 200, (
            f"Batch {index} falló: {response.status_code} - {response.text}"
        )
        data = response.json()
        assert latency < 500.0, f"Latencia excesiva en batch {index}: {latency:.2f} ms"
        print(
            f" [OK] Lote {index}: Nivel={data['attention_level']} | "
            f"Score={data['attention_score']} | Latencia={latency:.2f}ms "
            f"(ML={data['inference_time_ms']}ms)"
        )
        last_data = data

    print(
        f"      Intervención disparada: {last_data['intervention_triggered']} | "
        f"ID={last_data['intervention_id']}"
    )
    return last_data.get("intervention_id"), last_data.get("quiz_payload")


def run_pi_03_intervention_finalize_and_analytics(
    token,
    session_id,
    user_id,
    activity_id,
    course_id,
    intervention_id,
    quiz_payload,
):
    """
    PI-03: Respuesta a microquiz, finalización server-to-server y dashboard HMAC.
    """
    print("\n" + "=" * 70)
    print("EJECUTANDO PRUEBA PI-03: Microquiz + Finalización + Gradebook")
    print("=" * 70)

    headers = {
        "Authorization": f"Bearer {token}",
        "Content-Type": "application/json",
    }

    if intervention_id and quiz_payload:
        selected_answer = quiz_payload["opciones"][0]
        payload_resp = {
            "intervention_id": intervention_id,
            "respuesta_seleccionada": selected_answer,
            "tiempo_respuesta_seg": 4.5,
        }

        t0 = time.perf_counter()
        res = requests.post(
            f"{API_BASE}/api/v1/interventions/respond",
            json=payload_resp,
            headers=headers,
            timeout=15,
        )
        latency = (time.perf_counter() - t0) * 1000
        assert res.status_code == 200, f"Respuesta falló: {res.status_code} - {res.text}"
        data = res.json()
        print(f" [OK] Intervención procesada en {latency:.2f} ms.")
        print(f"      ¿Correcta?: {data['es_correcta']}")
        print(f"      Feedback: {data['feedback']}")
    else:
        print(" [AVISO] No se disparó intervención; se valida igualmente la finalización.")

    # Finalización server-to-server firmada con HMAC.
    min_reading_time = 0
    grade_max = 100.0
    timestamp = int(time.time())
    nonce = uuid.uuid4().hex
    canonical = (
        f"finalize:{session_id}:{user_id}:{activity_id}:{course_id}:"
        f"{min_reading_time}:{format_grade(grade_max)}:{timestamp}:{nonce}"
    )
    finalize_payload = {
        "user_id": user_id,
        "activity_id": activity_id,
        "course_id": course_id,
        "min_reading_time": min_reading_time,
        "grade_max": grade_max,
        "timestamp": timestamp,
        "nonce": nonce,
        "signature": sign(canonical),
    }

    res_finalize = requests.post(
        f"{API_BASE}/api/v1/sessions/{session_id}/finalize",
        json=finalize_payload,
        timeout=15,
    )
    assert res_finalize.status_code == 200, (
        f"Finalización falló: {res_finalize.status_code} - {res_finalize.text}"
    )
    summary = res_finalize.json()
    assert summary["completed"] is True, "La sesión no quedó completada"
    print(
        f" [OK] Sesión finalizada: atención={summary['attention_average']}% | "
        f"microquices={summary['quizzes_correct']}/{summary['quizzes_answered']} | "
        f"nota={summary['final_grade']}/{summary['grademax']}"
    )

    # Dashboard analítico autenticado con HMAC server-to-server.
    analytics_timestamp = int(time.time())
    analytics_nonce = uuid.uuid4().hex
    analytics_canonical = (
        f"analytics:{activity_id}:{course_id}:{analytics_timestamp}:{analytics_nonce}"
    )
    analytics_headers = {
        "X-NeuroLearn-Activity": str(activity_id),
        "X-NeuroLearn-Course": str(course_id),
        "X-NeuroLearn-Timestamp": str(analytics_timestamp),
        "X-NeuroLearn-Nonce": analytics_nonce,
        "X-NeuroLearn-Signature": sign(analytics_canonical),
    }

    res_dash = requests.get(
        f"{API_BASE}/api/v1/analytics/activity/{activity_id}",
        headers=analytics_headers,
        timeout=15,
    )
    assert res_dash.status_code == 200, (
        f"Dashboard falló: {res_dash.status_code} - {res_dash.text}"
    )
    dash_data = res_dash.json()
    print(" [OK] Dashboard Docente actualizado:")
    print(
        f"      Alumnos={dash_data['total_students']} | "
        f"Atención={dash_data['average_attention']}% | "
        f"Intervenciones={dash_data['interventions_count']} | "
        f"Puntos={len(dash_data['timeline'])}"
    )

    # El endpoint ya no debe ser público.
    res_public = requests.get(
        f"{API_BASE}/api/v1/analytics/activity/{activity_id}", timeout=15
    )
    assert res_public.status_code == 401, "El dashboard sigue siendo público"
    print(" [OK] Acceso anónimo al dashboard rechazado (HTTP 401).")

    return summary


def run_pi_04_docker_end_to_end():
    """
    PI-04: Healthcheck y modelo en RAM.
    """
    print("\n" + "=" * 70)
    print("EJECUTANDO PRUEBA PI-04: Verificación End-to-End y Salud del Modelo en RAM")
    print("=" * 70)

    t0 = time.perf_counter()
    res = requests.get(f"{API_BASE}/api/v1/health", timeout=15)
    latency = (time.perf_counter() - t0) * 1000

    assert res.status_code == 200, f"Healthcheck falló: {res.status_code}"
    data = res.json()
    assert data["status"] == "healthy", "Estado no healthy"
    assert data["model_loaded_in_ram"] is True, "El modelo ML NO está en RAM"

    print(f" [OK] Microservicio saludable en {latency:.2f} ms.")
    print(
        f"      Status={data['status']} | Modelo en RAM={data['model_loaded_in_ram']} | "
        f"Versión={data['version']}"
    )
    print("=" * 70)
    print("¡TODAS LAS PRUEBAS DE INTEGRACIÓN (PI-01 a PI-04) COMPLETADAS CON ÉXITO!")
    print("=" * 70)


if __name__ == "__main__":
    try:
        token, session_id, user_id, activity_id, course_id = run_pi_02_auth_handshake()
        intervention_id, quiz_payload = run_pi_01_event_batch_ingest(
            token, session_id, user_id, activity_id, course_id
        )
        run_pi_03_intervention_finalize_and_analytics(
            token,
            session_id,
            user_id,
            activity_id,
            course_id,
            intervention_id,
            quiz_payload,
        )
        run_pi_04_docker_end_to_end()
    except Exception as exc:
        print(f"\n[ERROR EN PRUEBAS]: {exc}")
        sys.exit(1)
