/**
 * NeuroLearn Teacher Dashboard Widget (AMD Module)
 *
 * Renderizador de series temporales y visualización gráfica en Canvas HTML5
 * para el panel de reportes analíticos de Moodle.
 *
 * @module     mod_neurolearn/dashboard_widget
 * @copyright  2026 NeuroLearn Team - PoliByte Innovation Challenge
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    'use strict';

    /**
     * Dibuja un mensaje cuando no hay datos reales.
     *
     * @param {CanvasRenderingContext2D} ctx
     * @param {number} width
     * @param {number} height
     */
    function renderEmptyState(ctx, width, height) {
        ctx.clearRect(0, 0, width, height);
        ctx.fillStyle = '#64748b';
        ctx.font = '14px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('Sin datos analíticos disponibles todavía.', width / 2, height / 2);
        ctx.textAlign = 'start';
    }

    /**
     * Dibuja la curva temporal de atención en el elemento Canvas.
     *
     * @param {HTMLCanvasElement} canvas
     * @param {Array} data Puntos de la serie temporal [{timestamp, score, level}]
     * @param {number} threshold Umbral de baja atención (0.0 - 1.0)
     */
    function renderChart(canvas, data, threshold) {
        if (!canvas) {
            return;
        }

        const ctx = canvas.getContext('2d');
        const width = canvas.parentElement.clientWidth || 800;
        const height = 240;
        canvas.width = width;
        canvas.height = height;

        const points = Array.isArray(data) ? data.filter(function(p) {
            return p && typeof p.score === 'number';
        }) : [];

        if (points.length === 0) {
            renderEmptyState(ctx, width, height);
            return;
        }

        ctx.clearRect(0, 0, width, height);

        const padding = { top: 30, right: 30, bottom: 40, left: 50 };
        const chartW = width - padding.left - padding.right;
        const chartH = height - padding.top - padding.bottom;

        // Ejes y líneas de fondo
        ctx.strokeStyle = '#e2e8f0';
        ctx.lineWidth = 1;
        ctx.font = '11px sans-serif';
        ctx.fillStyle = '#64748b';

        // Líneas guía horizontales (0%, 25%, 50%, 75%, 100%)
        [0, 25, 50, 75, 100].forEach(function(val) {
            const y = padding.top + chartH - (val / 100) * chartH;
            ctx.beginPath();
            ctx.moveTo(padding.left, y);
            ctx.lineTo(padding.left + chartW, y);
            ctx.stroke();
            ctx.fillText(`${val}%`, 15, y + 4);
        });

        // Línea de umbral de baja atención (configurable desde la actividad).
        const thresholdPct = Math.round((threshold || 0.40) * 100);
        const threshY = padding.top + chartH - (thresholdPct / 100) * chartH;
        ctx.strokeStyle = '#fca5a5';
        ctx.setLineDash([5, 5]);
        ctx.beginPath();
        ctx.moveTo(padding.left, threshY);
        ctx.lineTo(padding.left + chartW, threshY);
        ctx.stroke();
        ctx.setLineDash([]);
        ctx.fillStyle = '#dc2626';
        ctx.fillText(`Umbral Active Recall (${thresholdPct}%)`, padding.left + 5, threshY - 5);

        // Trazar línea de la serie de atención
        const stepX = chartW / (points.length - 1 || 1);
        ctx.beginPath();
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#2563eb';

        points.forEach(function(p, i) {
            const scoreVal = Math.max(0, Math.min(100, p.score * 100));
            const x = padding.left + i * stepX;
            const y = padding.top + chartH - (scoreVal / 100) * chartH;

            if (i === 0) {
                ctx.moveTo(x, y);
            } else {
                ctx.lineTo(x, y);
            }
        });
        ctx.stroke();

        // Relleno gradiente bajo la curva
        ctx.lineTo(padding.left + chartW, padding.top + chartH);
        ctx.lineTo(padding.left, padding.top + chartH);
        ctx.closePath();
        const grad = ctx.createLinearGradient(0, padding.top, 0, padding.top + chartH);
        grad.addColorStop(0, 'rgba(37, 99, 235, 0.25)');
        grad.addColorStop(1, 'rgba(37, 99, 235, 0.0)');
        ctx.fillStyle = grad;
        ctx.fill();

        // Puntos y etiquetas
        points.forEach(function(p, i) {
            const scoreVal = Math.max(0, Math.min(100, p.score * 100));
            const x = padding.left + i * stepX;
            const y = padding.top + chartH - (scoreVal / 100) * chartH;

            ctx.fillStyle = scoreVal < thresholdPct ? '#ef4444' : '#2563eb';
            ctx.beginPath();
            ctx.arc(x, y, 4, 0, Math.PI * 2);
            ctx.fill();

            // Etiqueta del eje X (timestamp real enviado por el backend).
            ctx.fillStyle = '#64748b';
            const label = p.timestamp || p.t || `${i * 5}s`;
            ctx.fillText(label, Math.max(padding.left, x - 18), padding.top + chartH + 20);
        });
    }

    return {
        /**
         * Inicializa el widget analítico docente.
         *
         * @param {object} config
         */
        init: function(config) {
            const canvas = document.getElementById('neurolearn-attention-chart');
            if (!canvas) {
                return;
            }

            const threshold = config.attentionThreshold || 0.40;
            renderChart(canvas, config.chartData, threshold);

            window.addEventListener('resize', function() {
                renderChart(canvas, config.chartData, threshold);
            });
        }
    };
});
