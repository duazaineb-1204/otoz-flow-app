/**
 * The 7 sections of Add Car (design `ADDCAR_SECTIONS`) and the fields in
 * each, by their server names. Only Essentials (plus the purchase price)
 * is required; the rest can be filled later on the stages.
 */
export type AddCarSection = {
    key: string;
    required: boolean;
    fields: string[];
};

export const ADD_CAR_SECTIONS: AddCarSection[] = [
    {
        key: 'essentials',
        required: true,
        fields: [
            'folder_no',
            'reference_no',
            'purchase_date',
            'make_id',
            'car_model_id',
            'chassis_no',
        ],
    },
    {
        key: 'purchase',
        required: true,
        fields: [
            'purchase_source',
            'purchase_price',
            'purchase_currency',
            'sale_price',
            'sale_currency',
            'auction_site_id',
            'lot_no',
            'pos_no',
        ],
    },
    {
        key: 'vehicle',
        required: false,
        fields: [
            'destination_country_id',
            'dealer_id',
            'import_rule',
            'registration_year',
            'manufacture_month',
            'mileage_km',
        ],
    },
    {
        key: 'specs',
        required: false,
        fields: [
            'model_code',
            'engine_cc',
            'fuel_type',
            'transmission',
            'steering',
            'drive',
            'exterior_colour',
            'interior_colour',
            'doors',
            'seats',
        ],
    },
    {
        key: 'logistics',
        required: false,
        fields: ['shipping_agent_id', 'yard_id', 'load_port_id'],
    },
    { key: 'accessories', required: false, fields: ['accessories'] },
    {
        key: 'special',
        required: false,
        fields: ['inspection_override', 'has_shaken'],
    },
];

/** Required fields, marked with * on the form. */
export const ADD_CAR_REQUIRED = [
    'folder_no',
    'reference_no',
    'purchase_date',
    'make_id',
    'chassis_no',
    'purchase_price',
    'purchase_currency',
];

/** The section a field (or an error key like "accessories.3") belongs to. */
export function sectionOf(field: string): string | null {
    const name = field.split('.')[0];

    return ADD_CAR_SECTIONS.find((s) => s.fields.includes(name))?.key ?? null;
}

/**
 * The sections that have errors, in form order. The dialog opens the first
 * and marks the others.
 */
export function sectionsWithErrors(errors: Record<string, unknown>): string[] {
    const keys = new Set(
        Object.keys(errors)
            .map(sectionOf)
            .filter((key): key is string => key !== null),
    );

    return ADD_CAR_SECTIONS.map((s) => s.key).filter((key) => keys.has(key));
}
