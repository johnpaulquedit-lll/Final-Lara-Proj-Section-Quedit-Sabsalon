import Alpine from 'alpinejs';

window.Alpine = Alpine;

const pesos = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

function enableLiveSearch(form) {
    const results = document.getElementById(form.getAttribute('aria-controls'));
    const count = document.getElementById('result-count');
    const query = form.elements.namedItem('q');
    const status = form.elements.namedItem('status');
    const clear = form.querySelector('a');
    const error = form.querySelector('[role="alert"]');
    let timer;
    let request;

    function search(delay = 0) {
        clearTimeout(timer);
        request?.abort();
        const url = new URL(form.action);
        if (query.value.trim()) url.searchParams.set('q', query.value.trim());
        if (status.value) url.searchParams.set('status', status.value);

        clear.hidden = !url.search;
        error.hidden = true;
        results.setAttribute('aria-busy', 'true');
        timer = setTimeout(() => load(url), delay);
    }

    async function load(url) {
        request = new AbortController();
        const { signal } = request;
        try {
            const response = await fetch(url, { signal });
            if (response.redirected) {
                window.location.assign(url);
                return;
            }
            if (!response.ok) throw new Error('Search request failed');

            const html = await response.text();
            if (signal.aborted) return;
            const page = new DOMParser().parseFromString(html, 'text/html');
            const nextResults = page.getElementById(results.id);
            const nextCount = page.getElementById(count.id);
            if (!nextResults || !nextCount) throw new Error('Search results are missing');

            results.replaceChildren(...nextResults.children);
            count.textContent = nextCount.textContent;
            history.replaceState(history.state, '', url);
        } catch {
            if (!signal.aborted) error.hidden = false;
        } finally {
            if (!signal.aborted) results.removeAttribute('aria-busy');
        }
    }

    query.addEventListener('input', () => search(300));
    status.addEventListener('change', () => search());
    form.addEventListener('submit', event => {
        if (!error.hidden) return;
        event.preventDefault();
        search();
    });
    clear.addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        query.value = '';
        status.value = '';
        query.focus();
        search();
    });
}

document.querySelectorAll('form[data-live-search]').forEach(enableLiveSearch);

Alpine.data('salesChart', (history) => {
    let chart;
    const dates = new Intl.DateTimeFormat('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' });
    const periods = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeZone: 'UTC' });
    const compact = new Intl.NumberFormat('en-PH', {
        style: 'currency', currency: 'PHP', notation: 'compact', minimumFractionDigits: 0, maximumFractionDigits: 2,
    });
    const days = history.map(day => ({
        ...day,
        label: dates.format(new Date(day.date)),
        netCents: day.salesCents - day.refundCents,
    }));

    return {
        range: 30,
        failed: false,
        get rows() {
            return days.slice(-this.range);
        },
        get period() {
            return periods.formatRange(new Date(this.rows[0].date), new Date(days.at(-1).date));
        },
        get activeDays() {
            return this.rows.filter(day => day.completed || day.refundCents).reverse();
        },
        get hasActivity() {
            return this.activeDays.length > 0;
        },
        get netCents() {
            return this.rows.reduce((sum, day) => sum + day.netCents, 0);
        },
        money(cents) {
            return pesos.format(cents / 100);
        },
        get chartData() {
            return {
                labels: this.rows.map(day => day.label),
                values: this.rows.map(day => day.netCents / 100),
            };
        },
        selectRange(range) {
            this.range = range;
            if (chart) {
                const { labels, values } = this.chartData;
                chart.data.labels = labels;
                chart.data.datasets[0].data = values;
                chart.update('none');
            }
        },
        async init() {
            try {
                const { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip } = await import('chart.js');
                Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);
                const canvas = this.$refs.canvas;
                const styles = getComputedStyle(canvas);
                const color = name => styles.getPropertyValue('--' + name).trim();
                const { labels, values } = this.chartData;
                chart = new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels,
                        datasets: [{
                            label: 'Net sales',
                            data: values,
                            backgroundColor: context => color(context.raw < 0 ? 'warn' : 'bar'),
                            hoverBackgroundColor: context => color(context.raw < 0 ? 'warn' : 'blue'),
                            borderRadius: 4,
                            maxBarThickness: 50,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        interaction: { mode: 'index', intersect: false },
                        scales: {
                            x: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: {
                                    color: color('muted'), maxRotation: 0,
                                    maxTicksLimit: context => Math.max(3, Math.floor(context.chart.width / 82)),
                                },
                            },
                            y: {
                                beginAtZero: true,
                                border: { display: false },
                                grid: { color: context => context.tick.value === 0 ? color('muted') : color('line') },
                                ticks: {
                                    color: color('muted'), maxTicksLimit: 6, precision: 2,
                                    callback: value => compact.format(value),
                                },
                            },
                        },
                        plugins: {
                            tooltip: {
                                displayColors: false, padding: 12, backgroundColor: color('page'),
                                callbacks: {
                                    label: item => {
                                        const day = this.rows[item.dataIndex];
                                        return [
                                            'Sales  ' + this.money(day.salesCents),
                                            'Refunds  ' + this.money(day.refundCents),
                                            'Net sales  ' + this.money(day.netCents),
                                        ];
                                    },
                                },
                            },
                        },
                    },
                });
            } catch (error) {
                this.failed = true;
                console.error('Unable to load the sales chart', error);
            }
        },
        destroy() {
            chart?.destroy();
        },
    };
});

Alpine.data('saleForm', (products, initialItems, paymentMethod, cashReceived) => ({
    products,
    paymentMethod,
    cashReceived,
    items: [],
    nextKey: 0,
    submitting: false,
    init() {
        if (Array.isArray(initialItems) && initialItems.length) {
            initialItems.forEach(item => this.addItem(item));
        } else {
            this.addItem();
        }
    },
    addItem(item = {}) {
        this.items.push({
            key: this.nextKey++,
            product_id: item?.product_id ?? '',
            quantity: item?.quantity ?? 1,
            line_discount: item?.line_discount ?? '',
        });
    },
    cents(value) {
        return Math.round((Number(value) || 0) * 100);
    },
    money(cents) {
        return pesos.format(cents / 100);
    },
    gross(item) {
        return this.cents(products[item.product_id]?.price) * item.quantity;
    },
    itemError(item) {
        if (!item.product_id) return '';
        if (!products[item.product_id]) return 'Product unavailable. Choose another.';
        if (this.items.filter(row => String(row.product_id) === String(item.product_id)).length > 1) {
            return 'Combine this product on one line.';
        }
        if (this.cents(item.line_discount) > this.gross(item)) {
            return 'Discount exceeds the price of these items.';
        }
        return '';
    },
    exceedsStock(item) {
        return Number(item.quantity) > products[item.product_id]?.available;
    },
    get invalidItems() {
        return this.items.some(item => this.itemError(item)) || this.total > 999999999999;
    },
    get shortStock() {
        return this.items.some(item => this.exceedsStock(item));
    },
    get subtotal() {
        return this.items.reduce((sum, item) => sum + this.gross(item), 0);
    },
    get discount() {
        return this.items.reduce((sum, item) => sum + this.cents(item.line_discount), 0);
    },
    get total() {
        return this.subtotal - this.discount;
    },
    get invalidCash() {
        return this.paymentMethod === 'cash' && this.cashReceived !== ''
            && !/^\d{1,10}(?:\.\d{1,2})?$/.test(this.cashReceived);
    },
    get changeDue() {
        if (this.paymentMethod !== 'cash' || this.cashReceived === '') return 0;
        return this.cents(this.cashReceived) - this.total;
    },
}));

Alpine.start();
