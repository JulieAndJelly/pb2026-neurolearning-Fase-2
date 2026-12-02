/**
 * NeuroLearn Client-Side Passive Event Tracker (AMD Module)
 *
 * Captura asíncrona de microinteracciones del estudiante con batching de 5 segundos,
 * discriminación de rol (student-only), listeners pasivos y cola resiliente contra fallos de red.
 *
 * @module     mod_neurolearn/event_tracker
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['mod_neurolearn/active_recall_modal', 'core/ajax'], function(activeRecallModal, Ajax) {
    'use strict';

    let config = null;
    let timerId = null;
    let sessionStartTime = null;
    let lastActivityTime = null;
    let lastScrollY = window.scrollY || 0;

    // Buffer de acumulación en memoria
    let currentBatchEvents = [];
    let offlineQueue = [];
    let isDispatching = false;
    let isFinishing = false;
    let readingFinished = false;

    const MAX_OFFLINE_EVENTS = 500;

    /**
     * Registra un microevento en el búfer temporal.
     *
     * @param {string} tipo
     * @param {object} metadatos
     */
    function recordEvent(tipo, metadatos = {}) {
        if (!config || !config.isStudent || readingFinished) {
            return;
        }

        currentBatchEvents.push({
            tipo: tipo,
            timestamp: Date.now(),
            metadatos: metadatos
        });
    }

    /**
     * Configura los listeners del DOM con el flag { passive: true } para 60 FPS.
     */
    function setupEventListeners() {
        // 1. Scroll: cálculo del delta vertical
        window.addEventListener('scroll', function() {
            const currentY = window.scrollY || window.pageYOffset || 0;
            const delta = Math.abs(currentY - lastScrollY);
            lastScrollY = currentY;
            lastActivityTime = Date.now();

            if (delta > 2) {
                recordEvent('scroll', { delta_y: delta, scroll_top: currentY });
            }
        }, { passive: true });

        // 2. Clics en la lectura
        document.addEventListener('click', function(e) {
            lastActivityTime = Date.now();
            recordEvent('click', {
                target_tag: e.target ? e.target.tagName : 'UNKNOWN',
                x: e.clientX,
                y: e.clientY
            });
        }, { passive: true });

        // 3. Movimiento de puntero (detección de presencia sin saturar el bus)
        let lastMoveLogged = 0;
        document.addEventListener('mousemove', function() {
            const now = Date.now();
            lastActivityTime = now;
            // Throttle para mousemove (máximo 1 cada 500ms)
            if (now - lastMoveLogged > 500) {
                lastMoveLogged = now;
                recordEvent('mousemove', { time: now });
            }
        }, { passive: true });

        // 4. Cambios de visibilidad de pestaña (desconexión mental)
        document.addEventListener('visibilitychange', function() {
            const isHidden = document.hidden;
            recordEvent('visibilitychange', {
                tab_hidden: isHidden,
                estado: isHidden ? 'background' : 'foreground'
            });
        });

        // 5. Botón de finalización de lectura
        const btnFinish = document.getElementById('neurolearn-btn-finish');
        if (btnFinish) {
            btnFinish.addEventListener('click', function() {
                finishSession();
            });
        }
    }

    /**
     * Despacha el lote actual hacia la API de FastAPI.
     *
     * @param {boolean} force Envía el lote final aunque la lectura ya se haya marcado como terminada.
     */
    async function dispatchBatch(force = false) {
        if (isDispatching || !config || !config.isStudent || (readingFinished && !force)) {
            return;
        }

        isDispatching = true;
        const now = Date.now();
        const elapsedSec = Math.max(1, (now - sessionStartTime) / 1000);

        // Si no hubo eventos pero pasó tiempo de inactividad
        const inactivityMs = now - lastActivityTime;
        if (inactivityMs > 2500) {
            recordEvent('inactividad', { duracion_seg: Math.min(5.0, inactivityMs / 1000) });
        }

        // Mover eventos actuales a la cola
        const eventsToSend = [...offlineQueue, ...currentBatchEvents];
        currentBatchEvents = [];
        offlineQueue = [];

        if (eventsToSend.length === 0 && !force) {
            isDispatching = false;
            return;
        }

        const payload = {
            session_id: config.sessionId,
            user_id: config.userId,
            activity_id: config.activityId,
            course_id: config.courseId,
            window_duration_sec: (config.batchInterval || 5000) / 1000,
            tiempo_permanencia_sec: elapsedSec,
            min_reading_time_sec: config.minReadingTime || 0,
            attention_threshold: config.attentionThreshold || 0.40,
            events: eventsToSend
        };

        const controller = new AbortController();
        const timeoutId = setTimeout(function() {
            controller.abort();
        }, 10000);

        try {
            const response = await fetch(`${config.apiUrl}/api/v1/events/batch`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': `Bearer ${config.token}`
                },
                body: JSON.stringify(payload),
                signal: controller.signal
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();

            // Si el backend detectó baja atención y retornó un estímulo cognitivo
            if (data.intervention_triggered && data.quiz_payload) {
                activeRecallModal.show(data.quiz_payload, data.intervention_id, config);
            }

        } catch (error) {
            // En caso de fallo de red, reinsertar en la cola para el próximo ciclo
            console.warn('[NeuroLearn] Error de conexión, encolando lote para reintento:', error.message);
            const merged = [...eventsToSend, ...offlineQueue];
            offlineQueue = merged.slice(-MAX_OFFLINE_EVENTS);
        } finally {
            clearTimeout(timeoutId);
            isDispatching = false;
        }
    }

    /**
     * Finaliza la sesión de lectura, consolida la calificación en el backend y
     * la sincroniza con el Libro de Calificaciones de Moodle.
     */
    async function finishSession() {
        if (isFinishing || readingFinished) {
            return;
        }

        isFinishing = true;
        clearInterval(timerId);

        const btnFinish = document.getElementById('neurolearn-btn-finish');
        if (btnFinish) {
            btnFinish.disabled = true;
            btnFinish.textContent = 'Guardando sesión...';
        }

        // 1. Esperar brevemente a que termine un envío en curso y forzar el
        //    último lote para no perder los eventos previos al cierre.
        const waitStart = Date.now();
        while (isDispatching && Date.now() - waitStart < 3000) {
            await new Promise(function(resolve) {
                setTimeout(resolve, 50);
            });
        }
        await dispatchBatch(true);
        readingFinished = true;

        // 2. Consolidar en FastAPI y persistir la nota en Moodle (server-to-server).
        try {
            const [result] = await Ajax.call([{
                methodname: 'mod_neurolearn_finalize_session',
                args: {
                    cmid: config.cmId,
                    sessionid: config.sessionId
                }
            }]);

            if (btnFinish) {
                if (result && result.success) {
                    btnFinish.textContent = `✓ Sesión guardada — Nota: ${result.final_grade} / ${result.grademax}`;
                    btnFinish.classList.remove('btn-success');
                    btnFinish.classList.add('btn-secondary');
                } else {
                    btnFinish.disabled = false;
                    btnFinish.textContent = '⚠ Error al guardar — Reintentar';
                    btnFinish.classList.remove('btn-success', 'btn-secondary');
                    btnFinish.classList.add('btn-danger');
                    readingFinished = false;
                }
            }

            const banner = document.querySelector('.neurolearn-student-status');
            if (banner) {
                banner.textContent = '';
                const alert = document.createElement('div');
                if (result && result.success) {
                    alert.className = 'alert alert-success border shadow-sm py-2 px-3 mb-3';
                    const strong = document.createElement('strong');
                    strong.textContent = '🎉 Sesión completada: ';
                    alert.appendChild(strong);
                    alert.appendChild(document.createTextNode(
                        'Tus métricas de concentración y respuestas fueron guardadas en Moodle.'
                    ));
                } else {
                    alert.className = 'alert alert-danger border shadow-sm py-2 px-3 mb-3';
                    const strong = document.createElement('strong');
                    strong.textContent = '⚠ Error: ';
                    alert.appendChild(strong);
                    alert.appendChild(document.createTextNode(
                        'No se pudo guardar la calificación. Verifica la conexión e inténtalo nuevamente.'
                    ));
                }
                banner.appendChild(alert);
            }
        } catch (error) {
            console.error('[NeuroLearn] No se pudo finalizar la sesión:', error);
            if (btnFinish) {
                btnFinish.disabled = false;
                btnFinish.textContent = '⚠ Reintentar guardado';
            }
            readingFinished = false;
        } finally {
            isFinishing = false;
        }
    }

    return {
        /**
         * Inicializa el tracker pasivo con la configuración provista desde Moodle PHP.
         *
         * @param {object} userConfig
         */
        init: function(userConfig) {
            config = userConfig;

            // Validación estricta: si no es estudiante, abortar de inmediato
            if (!config || !config.isStudent) {
                console.info('[NeuroLearn] Modo no estudiante activo. Telemetría desactivada.');
                return;
            }

            sessionStartTime = Date.now();
            lastActivityTime = Date.now();
            lastScrollY = window.scrollY || 0;

            setupEventListeners();

            // Iniciar ciclo periódico de batching (cada 5000 ms)
            const interval = config.batchInterval || 5000;
            timerId = setInterval(dispatchBatch, interval);

            console.info(`[NeuroLearn] Tracker inicializado para sesión #${config.sessionId} (Intervalo: ${interval}ms)`);
        }
    };
});
