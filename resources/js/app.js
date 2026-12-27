import Alpine from 'alpinejs';

window.Alpine = Alpine;

const pesos = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

Alpine.data('saleForm', (products, initialItems) => ({
    products,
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
    get subtotal() {
        return this.items.reduce((sum, item) => sum + this.gross(item), 0);
    },
    get discount() {
        return this.items.reduce((sum, item) => sum + this.cents(item.line_discount), 0);
    },
}));

Alpine.start();
