/**
 * Stage work logic that runs in the browser: which fields show and in what
 * order (Basic: only what is left to fill, the rest folded away; Advanced:
 * every field), and how a value is labelled. Pure functions, tested in
 * tests/js/stageWorkRegression.mjs.
 */
export type FieldType =
    | 'select'
    | 'yesno'
    | 'bool'
    | 'check'
    | 'date'
    | 'text'
    | 'textarea'
    | 'email'
    | 'number'
    | 'money'
    | 'lookup'
    | 'identity'
    | 'payment';

export type Money = { amount: string | number; currency: string };

/** Finance's payment (set by hand until a ledger is connected). */
export type PaymentValue = {
    status: 'not_paid' | 'partially_paid' | 'fully_paid' | null;
    percentage: number | null;
    source: 'manual' | 'ledger' | null;
    reason: string | null;
    setAt: string | null;
};

export type StageField = {
    key: string;
    type: FieldType;
    group: 'jp' | 'pk' | 'insurance' | null;
    value: string | number | boolean | Money | PaymentValue | null;
    options: { value: string | number; label: string }[];
    visible: boolean;
    lock: string | null;
};

export type FieldLayout = {
    /** Fields shown open, by group (null = no group). */
    open: { group: StageField['group']; fields: StageField[] }[];
    /** Basic mode: filled fields, folded under "Already filled". */
    filled: StageField[];
    /** How many fields are hidden because they don't apply. */
    hidden: number;
};

export function isFilled(field: StageField): boolean {
    const value = field.value;

    if (field.type === 'check') {
        return value === true;
    }

    // The payment is done only once Fully Paid.
    if (field.type === 'payment') {
        return (value as PaymentValue | null)?.status === 'fully_paid';
    }

    return value !== null && value !== '';
}

/**
 * Splits a stage's fields for display. In Basic mode only the fields still
 * missing (or empty optional ones) stay open; filled ones fold away. Groups
 * keep their order (Japan side, Pakistan side, insurance).
 */
export function layoutFields(
    fields: StageField[],
    mode: 'basic' | 'advanced',
): FieldLayout {
    const shown = fields.filter((f) => f.visible);
    const hidden = fields.length - shown.length;
    const open = mode === 'basic' ? shown.filter((f) => !isFilled(f)) : shown;
    const filled = mode === 'basic' ? shown.filter(isFilled) : [];

    const groups: FieldLayout['open'] = [];

    for (const field of open) {
        const last = groups[groups.length - 1];

        if (last && last.group === field.group) {
            last.fields.push(field);
        } else {
            groups.push({ group: field.group, fields: [field] });
        }
    }

    return { open: groups, filled, hidden };
}

// vue-i18n's t: named values, or a number to pick the plural form.
type Translate = (
    key: string,
    params?: Record<string, unknown> | number,
) => string;

/** The translation key of a field's label: req.<scope>.<field>. */
export function fieldLabelKey(key: string): string {
    // The requirement reads "Fully paid"; the field itself is the payment status.
    return key === 'finance.payment_status' ? 'payment.status' : `req.${key}`;
}

/** A select option's label: months for IC validity, opt.<value> otherwise. */
export function optionLabel(
    field: StageField,
    option: { value: string | number; label: string },
    t: Translate,
): string {
    if (field.type === 'lookup') {
        return option.label;
    }

    if (field.key === 'insp_ship.ic_validity_months') {
        return t('stageWork.months', Number(option.value));
    }

    return t(`opt.${option.value}`);
}
