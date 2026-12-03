/**
 * NeuroLearn Client-Side Passive Event Tracker (AMD Module — v3.0)
 *
 * Captura asíncrona de microinteracciones del estudiante con batching de 5 segundos,
 * discriminación de rol (student-only), listeners pasivos (scroll, click, mousemove,
 * teclado y táctil), pausa automática mientras el modal de Active Recall está abierto,
 * gracia de re-orientación neurocognitiva post-cierre (20 s) y cola resiliente offline.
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

    // Estado neurocognitivo de pausas (v3)
    let isModalOpen = false;
    let graceUntil = 0;

    // Buffer de acumulación en memoria
    let currentBatchEvents = [];
    let offlineQueue = [];
    let isDispatching = false;
    let isFinishing = false;
    let readingFinished = false;

    const MAX_OFFLINE_EVENTS = 500;
    const INACTIVITY_THRESHOLD_MS = 4500; // v3: evita falsos positivos por pausas cortas de lectura (2.5s -> 4.5s)

    /**
     * Inicia o reinicia el ciclo periódico de batching.
     */
    function startDispatchTimer() {
        if (timerId) {
            clearInterval(timerId);
        }
        const interval = (config && config.batchInterval) ? config.batchInterval : 5000;
        timerId = setInterval(dispatchBatch, interval);
    }

    /**
     * Registra un microevento en el búfer temporal.
     *
     * @param {string} tipo
     * @param {object} metadatos
     */
    function recordEvent(tipo, metadatos = {}) {
        if (!config || !config.isStudent || readingFinished || isModalOpen) {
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

        // 2. Clics en la lectura (minimización LOPDP: sin coordenadas absolutas x/y)
        document.addEventListener('click', function(e) {
            lastActivityTime = Date.now();
            recordEvent('click', {
                target_tag: e.target ? e.target.tagName : 'UNKNOWN'
            });
        }, { passive: true });

        // 3. Movimiento de puntero (throttle 500ms)
        let lastMoveLogged = 0;
        document.addEventListener('mousemove', function() {
            const now = Date.now();
            lastActivityTime = now;
            if (now - lastMoveLogged > 500) {
                lastMoveLogged = now;
                recordEvent('mousemove', { time: now });
            }
        }, { passive: true });

        // 4. Navegación por teclado (v3: evita sesgo contra usuarios de teclado / lectores de pantalla)
        let lastKeyLogged = 0;
        document.addEventListener('keydown', function(e) {
            const navKeys = ['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Space', ' ', 'Home', 'End'];
            if (navKeys.indexOf(e.key) === -1) {
                return;
            }
            const now = Date.now();
            lastActivityTime = now;
            if (now - lastKeyLogged > 400) {
                lastKeyLogged = now;
                recordEvent('keydown', { delta_y: 40 });
            }
        }, { passive: true });

        // 5. Interacción táctil móvil/tablet (v3)
        let lastTouchLogged = 0;
        document.addEventListener('touchstart', function() {
            const now = Date.now();
            lastActivityTime = now;
            if (now - lastTouchLogged > 500) {
                lastTouchLogged = now;
                recordEvent('touch', { time: now });
            }
        }, { passive: true });

        document.addEventListener('touchmove', function() {
            const now = Date.now();
            lastActivityTime = now;
            if (now - lastTouchLogged > 500) {
                lastTouchLogged = now;
                recordEvent('touchmove', { delta_y: 30 });
            }
        }, { passive: true });

        // 6. Cambios de visibilidad de pestaña (desconexión mental)
        document.addEventListener('visibilitychange', function() {
            const isHidden = document.hidden;
            recordEvent('visibilitychange', {
                tab_hidden: isHidden,
                estado: isHidden ? 'background' : 'foreground'
            });
        });

        // 7. Botón de finalización de lectura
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

        // Pausa neurocognitiva: mientras el modal de Active Recall está abierto no se envían
        // lotes ni se registra inactividad falsa que penalice al estudiante.
        if (isModalOpen && !force) {
            return;
        }

        const now = Date.now();
        // Gracia de re-orientación tras cerrar el modal (task-switching cost: 20 s por defecto).
        if (!force && graceUntil > now) {
            currentBatchEvents = [];
            lastActivityTime = now;
            return;
        }

        isDispatching = true;
        const elapsedSec = Math.max(1, (now - sessionStartTime) / 1000);

        // Si pasó casi toda la ventana sin actividad real (4.5s+), registrar inactividad
        const inactivityMs = now - lastActivityTime;
        if (inactivityMs >= INACTIVITY_THRESHOLD_MS) {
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
            site_id: config.siteId || 'default',
            window_duration_sec: (config.batchInterval || 5000) / 1000,
            tiempo_permanencia_sec: elapsedSec,
            min_reading_time_sec: config.minReadingTime || 0,
            attention_threshold: config.attentionThreshold || 0.40,
            quiz_source_mode: config.quizSourceMode || 'custom_only',
            cooldown_seconds: config.cooldownSeconds || 90,
            max_interventions: config.maxInterventions !== undefined ? config.maxInterventions : 4,
            allow_repeat_questions: Boolean(config.allowRepeatQuestions),
            hysteresis_windows: config.hysteresisWindows || 3,
            modal_open: force ? false : isModalOpen,
            is_final_batch: Boolean(force),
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

            // Si el backend detectó baja atención sostenida y retornó un estímulo del Tema X
            // (nunca abrir un modal nuevo si el estudiante está finalizando la sesión).
            if (!force && data.intervention_triggered && data.quiz_payload && !isModalOpen) {
                isModalOpen = true;
                currentBatchEvents = [];
                activeRecallModal.show(data.quiz_payload, data.intervention_id, config, function() {
                    // Callback ejecutado al cerrar el modal: reactivar tracker con período de gracia
                    isModalOpen = false;
                    currentBatchEvents = [];
                    lastActivityTime = Date.now();
                    const graceMs = config.graceAfterModalMs !== undefined ? config.graceAfterModalMs : 20000;
                    graceUntil = Date.now() + graceMs;
                });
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
        // Cerrar cualquier modal pendiente para permitir guardar la sesión sin bloqueos
        // incluso si el estudiante no completó todos los quices configurados.
        if (typeof activeRecallModal.close === 'function') {
            activeRecallModal.close();
        }
        isModalOpen = false;
        graceUntil = 0;

        if (timerId) {
            clearInterval(timerId);
            timerId = null;
        }

        const btnFinish = document.getElementById('neurolearn-btn-finish');
        if (btnFinish) {
            btnFinish.disabled = true;
            btnFinish.textContent = 'Guardando sesión...';
        }

        // 1. Esperar brevemente a que termine un envío en curso y forzar el
        //    último lote para actualizar tiempo_activo_seg y no perder eventos.
        const waitStart = Date.now();
        while (isDispatching && Date.now() - waitStart < 3000) {
            await new Promise(function(resolve) {
                setTimeout(resolve, 50);
            });
        }
        await dispatchBatch(true);
        readingFinished = true;

        // 2. Consolidar en FastAPI y persistir la nota en Moodle (server-to-server).
        //    IMPORTANTE: core/ajax devuelve un Array de Promises ([Promise]), por lo que
        //    debe hacerse `await requests[0]` y NO `const [result] = await Ajax.call(...)`.
        try {
            const requests = Ajax.call([{
                methodname: 'mod_neurolearn_finalize_session',
                args: {
                    cmid: config.cmId,
                    sessionid: config.sessionId
                }
            }]);
            const result = await requests[0];

            if (btnFinish) {
                if (result && result.success) {
                    btnFinish.disabled = true;
                    btnFinish.textContent = `✓ Sesión guardada — Nota: ${result.final_grade} / ${result.grademax}`;
                    btnFinish.classList.remove('btn-success', 'btn-danger');
                    btnFinish.classList.add('btn-secondary');
                } else {
                    btnFinish.disabled = false;
                    btnFinish.textContent = '⚠ Error al guardar — Reintentar';
                    btnFinish.classList.remove('btn-success', 'btn-secondary');
                    btnFinish.classList.add('btn-danger');
                    readingFinished = false;
                    startDispatchTimer();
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
                        `Tus métricas y nota (${result.final_grade} / ${result.grademax}) fueron guardadas en Moodle.`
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
                btnFinish.classList.remove('btn-secondary');
                btnFinish.classList.add('btn-danger');
            }
            const banner = document.querySelector('.neurolearn-student-status');
            if (banner) {
                banner.textContent = '';
                const alert = document.createElement('div');
                alert.className = 'alert alert-warning border shadow-sm py-2 px-3 mb-3';
                const strong = document.createElement('strong');
                strong.textContent = 'ℹ Aviso: ';
                alert.appendChild(strong);
                const msg = (error && (error.message || error.error))
                    ? (error.message || error.error)
                    : 'No se pudo completar la sesión aún. Continúa leyendo e inténtalo nuevamente.';
                alert.appendChild(document.createTextNode(msg));
                banner.appendChild(alert);
            }
            readingFinished = false;
            // Fix sobre fef6982: reanudar el envío periódico para seguir acumulando tiempo activo.
            startDispatchTimer();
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
            isModalOpen = false;
            graceUntil = 0;

            setupEventListeners();
            startDispatchTimer();

            const interval = config.batchInterval || 5000;
            console.info(`[NeuroLearn] Tracker v3 inicializado para sesión #${config.sessionId} (Intervalo: ${interval}ms)`);
        }
    };
});
