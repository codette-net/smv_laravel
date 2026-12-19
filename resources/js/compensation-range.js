// Grammar and numeric limit come from the authoritative PHP FilterAmount rule.
export function parseFilterAmount(value, { pattern, spaces, maximum }) {
    value = String(value).replace(new RegExp('^' + spaces + '+|' + spaces + '+$', 'gu'), '');
    value = value.replace(new RegExp('^€' + spaces + '*', 'u'), '');
    if (! new RegExp('^' + pattern + '$', 'u').test(value)) return null;
    const amount = Number(value.replace(/[.,]/g, ''));
    return Number.isInteger(amount) && amount > 0 && amount <= maximum ? amount : null;
}

export default function compensationRange({ mode, minimum = '', maximum = '', rule }) {
    return {
        compensationMode: mode,
        minimum,
        maximum,
        ceiling: 10000,
        rule,
        init() { this.updateCeiling(); },
        get enabled() { return ['maand', 'uurloon', 'uurtarief', 'uur'].includes(this.compensationMode); },
        get step() { return this.compensationMode === 'maand' ? 100 : 5; },
        get minimumValue() { return this.parse(this.minimum) ?? 0; },
        get maximumValue() { return this.parse(this.maximum) ?? this.ceiling; },
        parse(value) { return parseFilterAmount(value, this.rule); },
        updateCeiling() {
            const initial = this.compensationMode === 'maand' ? 10000 : 250;
            const largest = Math.max(initial, this.parse(this.minimum) ?? 0, this.parse(this.maximum) ?? 0);
            this.ceiling = Math.min(this.rule.maximum, Math.ceil(largest / this.step) * this.step);
        },
        syncFromForm() {
            const form = this.$el.closest('form');
            this.compensationMode = form.querySelector('input[name="vergoeding"]').value;
            this.minimum = form.elements.namedItem('bedrag_van').value;
            this.maximum = form.elements.namedItem('bedrag_tot').value;
            this.updateCeiling();
        },
        changeMode(value) {
            if (value === this.compensationMode) return;
            this.compensationMode = value;
            this.minimum = '';
            this.maximum = '';
            this.$refs.minimum.value = '';
            this.$refs.maximum.value = '';
            this.updateCeiling();
        },
        typed(bound, value) {
            this[bound] = value;
            const amount = this.parse(value);
            const other = bound === 'minimum' ? 'maximum' : 'minimum';
            const otherAmount = this.parse(this[other]);
            if (amount !== null && otherAmount !== null
                && (bound === 'minimum' ? amount > otherAmount : amount < otherAmount)) {
                this[other] = String(amount);
                this.$refs[other].value = String(amount);
            }
            this.updateCeiling();
        },
        setAmount(bound, value) {
            value = Math.max(bound === 'maximum' ? 1 : 0, Math.min(this.rule.maximum, value));
            const text = value === 0 ? '' : String(value);
            this.typed(bound, text);
            this.$refs[bound].value = text;
        },
        slide(bound, value) { this.setAmount(bound, Math.round(Number(value) / this.step) * this.step); },
        adjust(bound, direction) {
            const current = bound === 'minimum' ? this.minimumValue : this.maximumValue;
            this.setAmount(bound, current + direction * this.step);
        },
    };
}
