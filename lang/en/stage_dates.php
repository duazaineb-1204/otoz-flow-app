<?php

// Date order checks on stage fields (UpdateStageFieldRequest).
return [
    'not_future' => 'This date can’t be in the future.',
    'after' => 'Must be after the :other.',
    'before' => 'Must be before the :other.',
    'labels' => [
        'forwarder' => [
            'etd' => 'ETD',
            'eta' => 'ETA',
        ],
        'export_cert' => [
            'issue_ec_date' => 'EC issue date',
            'ec_expiry_date' => 'EC expiry date',
        ],
    ],
];
