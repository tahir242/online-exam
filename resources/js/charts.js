// Chart initialiser (Chart.js, MIT). Any element with
//   data-chart='{"type":"bar|line|area|donut|pie","series":…,"labels"|"categories":…,"height":…,"horizontal":…,"stacked":…}'
// is replaced by an accessible chart in the brand palette. Loaded only on pages that include charts.
import {
    ArcElement, BarController, BarElement, CategoryScale, Chart, DoughnutController, Filler, Legend,
    LinearScale, LineController, LineElement, PieController, PointElement, Tooltip,
} from 'chart.js';

Chart.register(ArcElement, BarController, BarElement, CategoryScale, DoughnutController, Filler, Legend,
    LinearScale, LineController, LineElement, PieController, PointElement, Tooltip);

const css = (name, fallback) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
const palette = () => [css('--brand', '#2347A3'), '#0F766E', '#B45309', '#475569', '#7C3AED', '#0369A1', '#BE185D'];
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

Chart.defaults.font.family = 'Inter Variable, Inter, system-ui, sans-serif';
Chart.defaults.color = '#475569';
Chart.defaults.borderColor = '#E5E7EB';

function render(el) {
    if (el.dataset.rendered) return;
    const cfg = JSON.parse(el.dataset.chart);
    const type = cfg.type || 'bar';
    const round = type === 'donut' || type === 'pie';
    const colors = cfg.colors || palette();
    const labels = cfg.labels || cfg.categories || [];

    // Round charts take a flat list of numbers; the others take [{ name, data }].
    const datasets = round
        ? [{ data: cfg.series, backgroundColor: labels.map((_, i) => colors[i % colors.length]), borderWidth: 2, borderColor: '#fff' }]
        : cfg.series.map((s, i) => ({
            label: s.name,
            data: s.data,
            backgroundColor: type === 'area' ? colors[i % colors.length] + '33' : colors[i % colors.length],
            borderColor: colors[i % colors.length],
            borderWidth: type === 'line' || type === 'area' ? 2 : 0,
            borderRadius: type === 'bar' ? 4 : 0,
            fill: type === 'area',
            tension: 0.35,
            pointRadius: 0,
            maxBarThickness: 48,
        }));

    const total = round ? cfg.series.reduce((a, b) => a + Number(b || 0), 0) : null;
    const box = document.createElement('div');
    box.style.position = 'relative';
    box.style.height = (cfg.height || 280) + 'px';
    const canvas = document.createElement('canvas');
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', el.getAttribute('aria-label') || summary(cfg, labels));
    box.appendChild(canvas);
    el.replaceChildren(box);

    if (!labels.length && !round) {
        el.innerHTML = '<p class="py-10 text-center text-sm text-slate-500">No data yet</p>';
        el.dataset.rendered = '1';
        return;
    }

    new Chart(canvas, {
        type: round ? (type === 'donut' ? 'doughnut' : 'pie') : (type === 'area' ? 'line' : type),
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: reduceMotion ? false : { duration: 400 },
            indexAxis: cfg.horizontal ? 'y' : 'x',
            cutout: type === 'donut' ? '62%' : undefined,
            plugins: {
                legend: { display: round || cfg.series.length > 1, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                tooltip: round ? { callbacks: { label: (c) => `${c.label}: ${c.parsed} (${total ? Math.round(c.parsed / total * 100) : 0}%)` } } : {},
            },
            scales: round ? {} : {
                x: { stacked: !!cfg.stacked, grid: { display: false }, ticks: { maxRotation: 45, autoSkip: true } },
                y: { stacked: !!cfg.stacked, beginAtZero: true, ticks: { precision: 0 } },
            },
        },
    });
    el.dataset.rendered = '1';
}

/** A short text equivalent for screen readers. */
function summary(cfg, labels) {
    if (!Array.isArray(cfg.series) || !cfg.series.length) return 'Chart with no data';
    if (typeof cfg.series[0] === 'number') return 'Chart: ' + labels.map((l, i) => `${l} ${cfg.series[i]}`).join(', ');
    return 'Chart: ' + cfg.series.map((s) => `${s.name}: ` + labels.map((l, i) => `${l} ${s.data[i]}`).join(', ')).join('; ');
}

const init = () => document.querySelectorAll('[data-chart]').forEach(render);
document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', init) : init();
document.addEventListener('livewire:navigated', init);
