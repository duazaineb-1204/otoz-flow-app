<?php

/*
|--------------------------------------------------------------------------
| OTOZ Flow: fixed lists and rule constants
|--------------------------------------------------------------------------
| Small lists that only change with a code change live here (PLAN.md 3.2).
| Lists the team edits (makes, dealers, yards, inland companies …) are
| database tables instead, managed under Account > Lists.
|
| Values follow the reference app (../otoz-ops/config/flow.php) unless a
| comment says otherwise.
*/

return [

    /*
    | Money is always an amount plus one of these currencies. Nothing is ever
    | converted between currencies.
    */
    'currencies' => [
        'JPY' => ['symbol' => '¥', 'decimals' => 0],
        'USD' => ['symbol' => '$', 'decimals' => 2],
        'EUR' => ['symbol' => '€', 'decimals' => 2],
        'GBP' => ['symbol' => '£', 'decimals' => 2],
    ],

    'default_currency' => 'JPY',

    /*
    | Where the car was bought. Auction-site purchases get strict deadlines;
    | local-dealer purchases get the extra allowance below (default none).
    */
    'purchase_sources' => [
        'auction_site' => 'Auction Site',
        'local_dealer' => 'Local Company',
    ],

    'lenient_deadline_extra' => [
        'duration' => (int) env('FLOW_LENIENT_DEADLINE_EXTRA_DURATION', 0),
        'unit' => env('FLOW_LENIENT_DEADLINE_EXTRA_UNIT', 'hours'),
    ],

    /*
    | A car can be cancelled only in these stages (Car Sale to Forwarder).
    | The design allowed Finance too; PLAN.md conflict C3 keeps the reference.
    */
    'cancellable_stages' => [0, 1, 2, 3, 4],

    // From the design's Cancel dialog.
    'cancel_reasons' => [
        'customer_withdrew' => 'Customer withdrew',
        'auction_payment_failed' => 'Auction payment failed',
        'import_rule_not_met' => 'Import rule not met',
        'duplicate_folder' => 'Duplicate folder',
    ],

    // Archived cars stay listed for this long (tax records). Never deleted.
    'archive_retention_months' => (int) env('FLOW_ARCHIVE_RETENTION_MONTHS', 18),

    /*
    | A car is late after this many Japan working days in a stage, unless the
    | stage has its own target (PLAN.md conflict C4).
    */
    'late_after_working_days' => (int) env('FLOW_LATE_AFTER_WORKING_DAYS', 3),

    // Email safety: outside production all email goes to this address (or the log).
    'mail_safe_to' => env('FLOW_MAIL_SAFE_TO'),

    // Certificate expiry (EC, IC): reminders this many days before (PLAN.md 4.5).
    'certificate_expiry' => [
        'reminder_days' => [7, 5, 3, 2, 1],
    ],

    // Working days and stage ages are counted in Japan time.
    'timezone' => 'Asia/Tokyo',

    /*
    | Japan public holidays. Working days skip these and weekends.
    | Extend the list each year.
    */
    'japan_holidays' => [
        '2025-01-01', '2025-01-13', '2025-02-11', '2025-02-23', '2025-02-24',
        '2025-03-20', '2025-04-29', '2025-05-03', '2025-05-04', '2025-05-05',
        '2025-05-06', '2025-07-21', '2025-08-11', '2025-09-15', '2025-09-23',
        '2025-10-13', '2025-11-03', '2025-11-23',
        '2026-01-01', '2026-01-12', '2026-02-11', '2026-02-23', '2026-03-20',
        '2026-04-29', '2026-05-03', '2026-05-04', '2026-05-05', '2026-05-06',
        '2026-07-20', '2026-08-11', '2026-09-21', '2026-09-22', '2026-09-23',
        '2026-10-12', '2026-11-03', '2026-11-23',
        '2027-01-01', '2027-01-11', '2027-02-11', '2027-02-23', '2027-03-21',
        '2027-03-22', '2027-04-29', '2027-05-03', '2027-05-04', '2027-05-05',
        '2027-07-19', '2027-08-11', '2027-09-20', '2027-09-23', '2027-10-11',
        '2027-11-03', '2027-11-23',
    ],

    /*
    | Accessories ticked on Add Car. Ticking any turns on the Accessories
    | stage. The reference list; the design shows a shorter, different one
    | (PLAN.md conflict C11).
    */
    'accessories' => [
        'air_bags' => 'Air Bags',
        'dual_air_bags' => 'Dual Air Bags',
        'dual_air_conditioning' => 'Double Air Conditioning',
        'power_steering' => 'Power Steering',
        'power_window' => 'Power Windows',
        'power_mirror' => 'Power Mirrors',
        'central_locking' => 'Central Locking',
        'key_less_entry' => 'Key Less Entry',
        'push_start' => 'Push Start',
        'gps' => 'GPS',
        'tv_navi' => 'TV & Navi',
        'sun_roof' => 'Sun Roof',
        'cruise_control' => 'Cruise Control',
        'parking_sensor' => 'Parking Sensor',
        'rear_parking_camera' => 'Rear Parking Camera',
        'fog_lamps' => 'Fog Lamps',
        'hid' => 'HID',
        'leather_seats' => 'Leather Seats',
        'alloy_wheels' => 'Alloy Wheels',
        'grill_guard' => 'Grill Guard',
        'full_aero_kits' => 'Full Aero Kits',
        'roof_rails' => 'Roof Rails',
        'rear_spoiler' => 'Rear Spoiler',
        'pas' => 'Power Assisted Steering',
        'power_slide_doors' => 'Power Slide Doors',
    ],

    // Vehicle spec options on Add Car (design "Specs & appearance").
    'fuel_types' => ['petrol' => 'Petrol', 'diesel' => 'Diesel', 'hybrid' => 'Hybrid', 'electric' => 'Electric'],
    'transmissions' => ['automatic' => 'Automatic', 'manual' => 'Manual'],
    'steering' => ['right' => 'Right hand side', 'left' => 'Left hand side'],
    'drive' => ['2wd' => '2WD', '4wd' => '4WD'],

    /*
    | Document types. Important ones raise an alarm when missing (EC and AD
    | from Export Cert, ED from Forwarder); `multiple` allows several files;
    | `versions` keeps every upload (Copy BL) instead of replacing.
    */
    'document_types' => [
        'auction_sheet' => ['label' => 'Auction Sheet', 'important' => false],
        'auction_document' => ['label' => 'Auction Document', 'important' => true],
        'auction_invoice' => ['label' => 'Auction Invoice', 'important' => false],
        'proforma_invoice' => ['label' => 'Proforma Invoice', 'important' => false],
        'export_certificate' => ['label' => 'Export Certificate', 'important' => true],
        'english_ec' => ['label' => 'English EC', 'important' => false],
        'export_document' => ['label' => 'Export Document', 'important' => false],
        'ed_document' => ['label' => 'ED Document', 'important' => true],
        'inspection_certificate' => ['label' => 'Inspection Certificate', 'important' => false],
        'copy_bl' => ['label' => 'Copy BL', 'important' => false, 'versions' => true],
        'original_bl' => ['label' => 'Original BL', 'important' => false],
        'bl_surrendered' => ['label' => 'Surrendered BL', 'important' => false],
        'shipping_invoice' => ['label' => 'Shipping Invoice', 'important' => false],
        'commercial_invoice' => ['label' => 'Commercial Invoice', 'important' => false],
        'repair_invoice' => ['label' => 'Repair Invoice', 'important' => false],
        'insurance_document' => ['label' => 'Insurance Claim Document', 'important' => false],
        'cancellation_document' => ['label' => 'Cancellation Document', 'important' => false],
        'recycle_paper' => ['label' => 'Recycle Paper', 'important' => false],
        'yard_pictures' => ['label' => 'Yard Photos', 'important' => false, 'multiple' => true],
    ],

    // Uploads: 30 MB, images and PDF (svg left out: it can carry scripts).
    // Kept on a private disk and served only through the app's document routes.
    'documents_disk' => env('FLOW_DOCUMENTS_DISK', 'local'),
    'upload_max_kilobytes' => 30720,
    'upload_mimes' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'],

    // How an inland move is arranged.
    'inland_party_modes' => [
        'same_company' => 'One inland company',
        'separate_parties' => 'Separate sender and receiver',
    ],

];
