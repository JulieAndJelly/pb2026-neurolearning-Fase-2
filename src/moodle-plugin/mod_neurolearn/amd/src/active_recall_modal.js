/**
 * NeuroLearn Active Recall Interactive Modal (AMD Module — v3.0)
 *
 * Despliega estímulos cognitivos del Tema X sobre Moodle al detectar baja atención sostenida,
 * recolecta la respuesta, ofrece retroalimentación inmediata, cumple accesibilidad WCAG básica
 * (role="dialog", aria-modal, focus trap) y notifica al tracker al cerrarse (onClose).
 *
 * Todo el contenido dinámico se inserta con textContent para evitar XSS.
 *
 * @module     mod_neurolearn/active_recall_modal
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    'use strict';

    let currentModal = null;
    let modalShownTime = null;
    let answered = false;
    let onCloseCallback = null;
    let previouslyFocused = null;
    let keydownHandler = null;

    /**
     * Crea un elemento con clase y texto seguro.
     *
     * @param {string} tag
     * @param {string} className
     * @param {string} text
     * @returns {HTMLElement}
     */
    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    /**
     * Mezcla una copia del arreglo de opciones (Fisher-Yates) para evitar
     * sesgo posicional (ej. que la opción correcta aparezca siempre primera).
     *
     * @param {Array} items
     * @returns {Array}
     */
    function shuffleOptions(items) {
        const arr = items.slice();
        for (let i = arr.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            const tmp = arr[i];
            arr[i] = arr[j];
            arr[j] = tmp;
        }
        return arr;
    }

    /**
     * Cierra el modal actual, restaura foco y dispara onCloseCallback.
     */
    function closeModal() {
        if (keydownHandler) {
            document.removeEventListener('keydown', keydownHandler);
            keydownHandler = null;
        }
        if (currentModal) {
            currentModal.remove();
            currentModal = null;
        }
        answered = false;

        if (previouslyFocused && typeof previouslyFocused.focus === 'function') {
            try {
                previouslyFocused.focus();
            } catch (e) {
                // Ignorar si el elemento ya no está en el DOM.
            }
        }
        previouslyFocused = null;

        if (typeof onCloseCallback === 'function') {
            const cb = onCloseCallback;
            onCloseCallback = null;
            cb();
        }
    }

    return {
        /**
         * Cierra el modal activo si existe (p. ej. cuando el alumno finaliza la sesión).
         */
        close: closeModal,

        /**
         * Despliega el microquiz de Active Recall sobre la interfaz.
         *
         * @param {object} quiz Datos de la pregunta (id, pregunta, opciones, dificultad, tema)
         * @param {number} interventionId ID de la intervención en base de datos
         * @param {object} trackerConfig Configuración activa de la sesión
         * @param {function} onClose Callback opcional invocado cuando el alumno cierra el modal
         */
        show: function(quiz, interventionId, trackerConfig, onClose) {
            // Si ya hay un modal en pantalla, no duplicar
            if (currentModal || document.getElementById('neurolearn-active-modal')) {
                return;
            }

            modalShownTime = Date.now();
            answered = false;
            onCloseCallback = typeof onClose === 'function' ? onClose : null;
            previouslyFocused = document.activeElement;

            const mountPoint = document.getElementById('neurolearn-modal-root') || document.body;

            const overlay = el('div', 'neurolearn-modal-overlay');
            overlay.id = 'neurolearn-active-modal';
            overlay.setAttribute('role', 'dialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.setAttribute('aria-labelledby', 'nl-modal-title');

            const box = el('div', 'neurolearn-modal-box');
            box.setAttribute('tabindex', '-1');

            const header = el('div', 'neurolearn-modal-header');
            const badgeText = quiz.tema
                ? `Active Recall • ${quiz.tema}`
                : 'Active Recall • Recuperación Activa';
            header.appendChild(el('span', 'neurolearn-modal-badge', badgeText));
            const titleNode = el('h3', '', '🧠 Reactiva tu concentración');
            titleNode.id = 'nl-modal-title';
            header.appendChild(titleNode);

            const body = el('div', 'neurolearn-modal-body');
            body.appendChild(el(
                'p',
                'neurolearn-modal-intro',
                'Detectamos una caída sostenida de atención. Responder esta pregunta clave reactiva tu corteza prefrontal y afianza la memoria a largo plazo:'
            ));
            body.appendChild(el('h4', 'neurolearn-modal-question', quiz.pregunta || ''));

            const optionsContainer = el('div');
            optionsContainer.id = 'nl-options-container';
            optionsContainer.setAttribute('role', 'radiogroup');
            optionsContainer.setAttribute('aria-labelledby', 'nl-modal-title');

            // Nombre único por instancia + mezcla aleatoria + limpieza explícita de estado checked
            // para garantizar que NINGUNA respuesta aparezca pre-marcada ni resaltada al abrir.
            const radioGroupName = `nl-quiz-option-${interventionId}-${Date.now()}`;
            const optionItems = [];
            const rawOpciones = Array.isArray(quiz.opciones) ? quiz.opciones : [];
            const opciones = shuffleOptions(rawOpciones);
            opciones.forEach(function(opt, idx) {
                const optId = `nl-opt-${interventionId}-${idx}`;
                const label = el('label', 'neurolearn-option-item');
                label.setAttribute('for', optId);

                const input = document.createElement('input');
                input.type = 'radio';
                input.name = radioGroupName;
                input.id = optId;
                input.value = String(opt);
                input.checked = false;
                input.defaultChecked = false;
                input.setAttribute('autocomplete', 'off');

                label.appendChild(input);
                label.appendChild(el('span', 'neurolearn-option-text', opt));

                input.addEventListener('change', function() {
                    optionItems.forEach(function(item) {
                        item.classList.remove('is-selected');
                    });
                    if (input.checked) {
                        label.classList.add('is-selected');
                    }
                });

                optionItems.push(label);
                optionsContainer.appendChild(label);
            });

            const feedback = el('div', 'neurolearn-modal-feedback');
            feedback.id = 'nl-feedback-container';
            feedback.setAttribute('aria-live', 'polite');

            const actions = el('div', 'neurolearn-modal-actions');
            const btnSubmit = el('button', 'btn btn-primary', 'Validar Respuesta');
            btnSubmit.id = 'nl-btn-submit';
            btnSubmit.type = 'button';
            actions.appendChild(btnSubmit);

            body.appendChild(optionsContainer);
            body.appendChild(feedback);
            body.appendChild(actions);

            box.appendChild(header);
            box.appendChild(body);
            overlay.appendChild(box);
            mountPoint.appendChild(overlay);
            currentModal = overlay;

            // Accesibilidad WCAG: enfocar el contenedor del diálogo (NO el primer radio)
            // para que ninguna alternativa aparezca resaltada ni seleccionada al abrir.
            box.focus();

            keydownHandler = function(e) {
                if (e.key === 'Escape' && answered) {
                    closeModal();
                    return;
                }
                if (e.key !== 'Tab') {
                    return;
                }
                const focusables = overlay.querySelectorAll('input:not([disabled]), button:not([disabled])');
                if (!focusables.length) {
                    return;
                }
                const first = focusables[0];
                const last = focusables[focusables.length - 1];
                if (e.shiftKey && (document.activeElement === first || document.activeElement === box)) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            };
            document.addEventListener('keydown', keydownHandler);

            btnSubmit.addEventListener('click', async function() {
                if (answered) {
                    closeModal();
                    return;
                }

                const selected = overlay.querySelector(`input[name="${radioGroupName}"]:checked`);
                if (!selected) {
                    feedback.style.display = 'block';
                    feedback.classList.remove('is-correct', 'is-incorrect');
                    feedback.classList.add('is-incorrect');
                    feedback.textContent = 'Por favor selecciona una alternativa para continuar.';
                    return;
                }

                btnSubmit.disabled = true;
                btnSubmit.textContent = 'Evaluando...';
                const responseTimeSec = (Date.now() - modalShownTime) / 1000;

                const controller = new AbortController();
                const timeoutId = setTimeout(function() {
                    controller.abort();
                }, 10000);

                try {
                    const res = await fetch(`${trackerConfig.apiUrl}/api/v1/interventions/respond`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Authorization': `Bearer ${trackerConfig.token}`
                        },
                        body: JSON.stringify({
                            intervention_id: interventionId,
                            respuesta_seleccionada: selected.value,
                            tiempo_respuesta_seg: responseTimeSec
                        }),
                        signal: controller.signal
                    });

                    if (!res.ok) {
                        throw new Error(`HTTP ${res.status}`);
                    }

                    const data = await res.json();
                    answered = true;

                    // Bloquear cambio de alternativa tras evaluar.
                    overlay.querySelectorAll(`input[name="${radioGroupName}"]`).forEach(function(inp) {
                        inp.disabled = true;
                    });

                    feedback.style.display = 'block';
                    feedback.classList.remove('is-correct', 'is-incorrect');
                    feedback.classList.add(data.es_correcta ? 'is-correct' : 'is-incorrect');
                    feedback.textContent = '';

                    const title = data.es_correcta
                        ? '✓ ¡Excelente! Respuesta Correcta.'
                        : 'ℹ️ Respuesta no del todo acertada.';
                    const message = data.feedback || (data.es_correcta
                        ? 'Tu atención se ha reactivado. Continúa asimilando la lectura.'
                        : 'La respuesta correcta fortalece tus vías sinápticas. ¡Sigue adelante!');

                    feedback.appendChild(el('strong', '', title));
                    feedback.appendChild(el('p', '', message));

                    btnSubmit.disabled = false;
                    btnSubmit.textContent = 'Continuar con la Lectura';
                    btnSubmit.classList.remove('btn-primary');
                    btnSubmit.classList.add('btn-success');
                    btnSubmit.focus();
                } catch (err) {
                    console.error('[NeuroLearn] Error validando intervención:', err);
                    feedback.style.display = 'block';
                    feedback.classList.remove('is-correct', 'is-incorrect');
                    feedback.classList.add('is-incorrect');
                    feedback.textContent = 'No fue posible validar la respuesta. Revisa tu conexión e inténtalo nuevamente.';
                    btnSubmit.disabled = false;
                    btnSubmit.textContent = 'Reintentar';
                } finally {
                    clearTimeout(timeoutId);
                }
            });
        }
    };
});
