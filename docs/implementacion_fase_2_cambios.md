# Implementación Fase 2 — Cambios aplicados a NeuroLearn

> Documento de cierre técnico. Resume los cambios realizados para que el plugin
> `mod_neurolearn` funcione de extremo a extremo (Moodle ↔ FastAPI ↔ Gradebook)
> y las decisiones de seguridad adoptadas. No sustituye a `NOVEDADES.txt` ni al
> análisis de producción, que se conservan sin modificaciones.

## 1. Cadena funcional implementada

```
view.php ──handshake HMAC──> FastAPI /moodle/auth/token ──JWT──> tracker AMD
   │                                                              │
   │                                                    lotes de eventos (5 s)
   │                                                              ▼
   │                                                   /events/batch + ML
   │                                                              │
   │                                            Active Recall (microquiz)
   │                                                              ▼
   └── botón "Completar" ──core/ajax──> finalize_session.php ──HMAC──>
                                              /sessions/{id}/finalize
                                                              │
                                                              ▼
                                             neurolearn_save_student_grade()
                                                              │
                                                              ▼
                                                    Moodle Gradebook
```

## 2. Plugin Moodle (`src/moodle-plugin/mod_neurolearn`)

- **Ciclo de vida completo (`lib.php`)**: alta/edición/baja de instancias,
  creación y borrado del ítem de calificación, sincronización de notas,
  reinicio de curso y finalización por visualización o por calificación.
- **Formulario (`mod_form.php`)**: validación de tiempo mínimo, umbral de
  atención y nota máxima; el contenido de lectura usa el editor nativo.
- **Visor (`view.php`)**: evento `course_module_viewed`, marca de finalización,
  discriminación real de rol, aviso de privacidad y configuración del tracker.
- **Dashboard docente (`report.php`)**: KPIs reales, nota máxima real de la
  actividad, tabla por estudiante y recálculo de calificaciones con `sesskey`.
- **Página índice (`index.php`)**: eliminación del 404 al listar actividades.
- **Servicio externo (`classes/external/finalize_session.php` + `db/services.php`)**:
  cierra la sesión en FastAPI, guarda la nota calculada en el servidor y dispara
  el evento de sesión completada.
- **Eventos (`db/events.php`, `classes/observer.php`, `classes/event/*`)**:
  auditoría en `mdl_logstore_standard_log` y sincronización de finalización.
- **Privacidad (`classes/privacy/provider.php`)**: metadatos, exportación y
  borrado de datos por usuario/contexto conforme a la Privacy API.
- **Backup/Restore (`backup/moodle2/*`)**: corrige el error
  `Class "backup_neurolearn_activity_task" not found`.
- **Ajustes (`settings.php`)**: sin secreto por defecto, URL pública e interna,
  verificación TLS, CA opcional, intervalo de batching y seguimiento docente.
- **Idiomas**: cadenas completas en `lang/es` y `lang/en`.
- **AMD**: `event_tracker`, `dashboard_widget` y `active_recall_modal`
  reescritos; los `amd/build/*.min.js` se mantienen sincronizados con `amd/src`.

## 3. Backend FastAPI (`src/backend`)

- **Secretos por entorno (`core/config.py`)**: en producción el arranque falla
  si faltan `MOODLE_NEUROLEARN_SECRET_KEY` o `JWT_SECRET_KEY`; en desarrollo se
  generan secretos efímeros y se advierte por consola.
- **Nonces persistentes (`models/analytics_models.py`, `core/security.py`)**:
  tabla `auth_nonces` con unicidad y expiración. Bloquea la repetición de firmas
  incluso con varias réplicas o tras reiniciar la API.
- **Autorización por sesión (`core/security.py`)**: los endpoints de eventos e
  intervenciones verifican que `session_id`, `user_id`, `activity_id` y
  `course_id` coincidan con los claims del JWT.
- **Finalización server-to-server (`endpoints/sessions.py`)**: firma HMAC
  `finalize:...`, verificación de pertenencia, tiempo mínimo de lectura real y
  cálculo de nota en el servidor.
- **Analítica autenticada (`endpoints/analytics.py`)**: exige JWT docente o
  firma HMAC de `report.php`; serie temporal con marcas de tiempo reales y sin
  el límite artificial de 50 puntos.
- **Tiempo activo de lectura**: nueva columna `sesiones.tiempo_activo_seg`,
  actualizada con el máximo reportado por el tracker. El tiempo mínimo ya no se
  valida solo con el reloj de pared.
- **Sesiones abandonadas**: una sesión activa de más de 4 horas se cierra y se
  crea una nueva en el siguiente handshake.
- **Fórmula de nota**: `grademax × (0.6 × atención + 0.4 × retención)` cuando
  hubo microquices; si el motor nunca disparó uno, la nota se calcula solo con
  la atención para no penalizar al estudiante.
- **Migración idempotente (`core/database.py`)**: `ADD COLUMN IF NOT EXISTS`
  para instalaciones analíticas ya creadas.
- **Limpieza de nonces expirados** en cada consumo.

## 4. Infraestructura y pruebas

- **`docker-compose.yml`**: secretos obligatorios vía `.env`, healthcheck del
  API, dependencia Moodle → API saludable y montaje correcto de `src/scripts`.
- **`.env.example`**: plantilla con secretos a reemplazar, ventanas anti-replay,
  pesos de la fórmula y CORS.
- **`src/scripts/package_plugin.py`**: genera el ZIP con raíz `neurolearn/` y
  permisos `0644`; valida estructura y legibilidad.
- **`scripts/seed_demo.php`**: ya no escribe un secreto hardcodeado; lo toma de
  `MOODLE_NEUROLEARN_SECRET_KEY`.
- **`tests/test_fase_2_integration.py`**: PI-01 a PI-04 adaptadas al puerto
  8010, al secreto por entorno, al anti-replay persistente, a la finalización
  firmada y al dashboard autenticado.

## 5. Verificaciones ejecutadas

```bash
python -m compileall -q src/backend/app tests/test_fase_2_integration.py scripts
node --check src/moodle-plugin/mod_neurolearn/amd/src/event_tracker.js
node --check src/moodle-plugin/mod_neurolearn/amd/src/dashboard_widget.js
node --check src/moodle-plugin/mod_neurolearn/amd/src/active_recall_modal.js
python src/scripts/package_plugin.py
```

La importación de `app.main` registra correctamente las rutas:

```
/api/v1/moodle/auth/token
/api/v1/events/batch
/api/v1/interventions/respond
/api/v1/sessions/{session_id}/finalize
/api/v1/analytics/activity/{activity_id}
/api/v1/health
```

Las firmas HMAC de finalización y analítica se validaron contra el mismo
canónico que usa `api_client.php`.

## 6. Limitaciones conocidas

- La suite PI-01..PI-04 requiere el stack Docker levantado y los secretos
  exportados; no se ejecutó contra contenedores en esta sesión.
- El ZIP debe regenerarse y reinstalarse (o actualizar su `sha256`) cada vez que
  cambie el plugin, tal como se indica en el README.
- La retención/particionado histórico de la tabla `eventos` queda como tarea de
  operación (ver `NOVEDADES.txt`); no bloquea el flujo funcional del MVP.
