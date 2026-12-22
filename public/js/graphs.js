// The green, the orange and the blue can be told apart by color blind people
const COLORS = { blue: '#0069d9', orange: '#e8590c', green: '#2f9e77', gray: '#adb5bd' };

const lib = {
    init: () => {
        document.querySelectorAll('.account-picker').forEach(lib.initAccountPicker);
        // Chart.js measures the labels when drawing: the font must be there
        document.fonts.load('1rem Inter').finally(() => document.querySelectorAll('[data-graph]').forEach(lib.draw));
    },

    /**
     * Options, from the data-graph attribute:
     *  - type: "bar" or "line"
     *  - currency: the code of the currency of every amount
     *  - labels: the names of the points, usually months
     *  - datasets: a list of { label, data, color, fill }
     *  - horizontal, stacked: for bars
     */
    draw: (canvas) => {
        const { type, currency, labels, datasets, horizontal = false, stacked = false } = JSON.parse(canvas.dataset.graph);
        const locale = document.documentElement.lang;
        const symbol = new Intl.NumberFormat(locale, { style: 'currency', currency })
            .formatToParts(0)
            .find((part) => part.type === 'currency').value;
        const format = (amount, digits) => `${amount.toLocaleString(locale, { minimumFractionDigits: digits, maximumFractionDigits: digits })} ${symbol}`;

        const amountAxis = {
            stacked,
            beginAtZero: true,
            border: { display: false },
            grid: { color: '#e9ecef' },
            ticks: { maxTicksLimit: 6, callback: (amount) => format(amount, 0) },
        };
        const labelAxis = { stacked, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: !horizontal } };

        Chart.defaults.font.family = 'Inter, sans-serif';
        Chart.defaults.color = '#5c636a';

        new Chart(canvas, {
            type,
            data: {
                labels: Object.values(labels),
                datasets: Object.values(datasets).map(({ label, data, color, fill = false }) => ({
                    label,
                    data: Object.values(data),
                    fill,
                    backgroundColor: type === 'line' ? `${COLORS[color]}1a` : COLORS[color],
                    borderColor: COLORS[color],
                    borderWidth: type === 'line' ? 2 : 0,
                    borderRadius: 2,
                    maxBarThickness: 28,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                })),
            },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                maintainAspectRatio: false,
                animation: false,
                interaction: { mode: 'index', axis: horizontal ? 'y' : 'x', intersect: false },
                scales: horizontal ? { x: amountAxis, y: labelAxis } : { x: labelAxis, y: amountAxis },
                plugins: {
                    legend: {
                        align: 'end',
                        labels: { boxWidth: 12, boxHeight: 12, padding: 16, generateLabels: lib.generateLegend },
                    },
                    tooltip: {
                        callbacks: {
                            label: ({ dataset, raw }) => ` ${dataset.label}: ${format(raw, 2)}`,
                            labelColor: ({ dataset }) => ({ backgroundColor: dataset.borderColor, borderColor: dataset.borderColor }),
                        },
                    },
                },
            },
        });
    },

    // Plain squares, also for lines
    generateLegend: (chart) => Chart.defaults.plugins.legend.labels.generateLabels(chart).map((item) => ({
        ...item,
        fillStyle: chart.data.datasets[item.datasetIndex].borderColor,
        lineWidth: 0,
    })),

    /**
     * A regular form, which also:
     *  - shows the accounts of the chosen currency only
     *  - saves the picked accounts in the browser
     */
    initAccountPicker: (picker) => {
        const form = picker.querySelector('form');
        const groups = [...form.querySelectorAll('fieldset')];
        const getInputs = (elements) => elements.flatMap((element) => [...element.querySelectorAll('[type=checkbox]')]);
        const getVisibleInputs = () => getInputs(groups.filter((group) => !group.hidden));
        const update = () => {
            const inputs = getVisibleInputs();
            form.querySelector('.btn-primary').disabled = inputs.length > 0 && !inputs.some((input) => input.checked);
        };
        const checkAll = (checked) => {
            getVisibleInputs().forEach((input) => { input.checked = checked; });
            update();
        };

        form.querySelector('.select-all').addEventListener('click', () => checkAll(true));
        form.querySelector('.clear-all').addEventListener('click', () => checkAll(false));

        form.addEventListener('change', ({ target }) => {
            if (target.name === 'currency') {
                groups.forEach((group) => { group.hidden = group.dataset.currency !== target.value; });
            }
            update();
        });

        form.addEventListener('submit', () => {
            // No account in the url means all of them, including the ones created later
            const lists = form.elements.currency ? groups.map((group) => [group]) : [groups];
            lists.map(getInputs)
                .filter((inputs) => inputs.every((input) => input.checked))
                .flat()
                .forEach((input) => { input.disabled = true; });

            const choice = new URLSearchParams(new FormData(form));
            ['month', 'year'].forEach((name) => choice.delete(name));
            localStorage.setItem(picker.dataset.storageKey, choice);
        });

        document.addEventListener('click', ({ target }) => {
            if (!picker.contains(target)) {
                picker.open = false;
            }
        });
    },
};

export default lib;
