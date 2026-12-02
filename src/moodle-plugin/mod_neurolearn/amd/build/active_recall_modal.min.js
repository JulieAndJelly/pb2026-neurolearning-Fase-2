/**
 * NeuroLearn Active Recall Interactive Modal (AMD Module)
 *
 * Despliega estímulos cognitivos en la interfaz de Moodle al detectar baja atención,
 * recolecta la respuesta del estudiante y ofrece retroalimentación neuroeducativa inmediata.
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
     * Cierra el modal actual.
     */
    function closeModal() {
        if (currentModal) {
            currentModal.remove();
            currentModal = null;
        }
        answered = false;
    }

    return {
        /**
         * Despliega el microquiz de Active Recall sobre la interfaz.
         *
         * @param {object} quiz Datos de la pregunta (id, pregunta, opciones, dificultad)
         * @param {number} interventionId ID de la intervención en base de datos
         * @param {object} trackerConfig Configuración activa de la sesión
         */
        show: function(quiz, interventionId, trackerConfig) {
            // Si ya hay un modal en pantalla, no duplicar
            if (currentModal || document.getElementById('neurolearn-active-modal')) {
                return;
            }

            modalShownTime = Date.now();
            answered = false;

            const mountPoint = document.getElementById('neurolearn-modal-root') || document.body;

            const overlay = el('div', 'neurolearn-modal-overlay');
            overlay.id = 'neurolearn-active-modal';

            const box = el('div', 'neurolearn-modal-box');

            const header = el('div', 'neurolearn-modal-header');
            header.appendChild(el('span', 'neurolearn-modal-badge', 'Active Recall • Recuperación Activa'));
            header.appendChild(el('h3', '', '🧠 Reactiva tu concentración'));

            const body = el('div', 'neurolearn-modal-body');
            body.appendChild(el(
                'p',
                'neurolearn-modal-intro',
                'Detectamos un breve lapso de atención. Responder una pregunta clave reactiva tu corteza prefrontal y afianza la memoria a largo plazo:'
            ));
            body.appendChild(el('h4', 'neurolearn-modal-question', quiz.pregunta || ''));

            const optionsContainer = el('div');
            optionsContainer.id = 'nl-options-container';

            const optionItems = [];
            const opciones = Array.isArray(quiz.opciones) ? quiz.opciones : [];
            opciones.forEach(function(opt, idx) {
                const optId = `nl-opt-${idx}`;
                const label = el('label', 'neurolearn-option-item');
                label.setAttribute('for', optId);

                const input = document.createElement('input');
                input.type = 'radio';
                input.name = 'nl-quiz-option';
                input.id = optId;
                input.value = String(opt);

                label.appendChild(input);
                label.appendChild(el('span', 'neurolearn-option-text', opt));

                label.addEventListener('click', function() {
                    optionItems.forEach(function(item) {
                        item.classList.remove('is-selected');
                    });
                    label.classList.add('is-selected');
                });

                optionItems.push(label);
                optionsContainer.appendChild(label);
            });

            const feedback = el('div', 'neurolearn-modal-feedback');
            feedback.id = 'nl-feedback-container';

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

            btnSubmit.addEventListener('click', async function() {
                if (answered) {
                    closeModal();
                    return;
                }

                const selected = overlay.querySelector('input[name="nl-quiz-option"]:checked');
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
