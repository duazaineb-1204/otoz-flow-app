<?php

// ステージ項目の日付の前後チェック（UpdateStageFieldRequest）。
return [
    'not_future' => '未来の日付は入力できません。',
    'after' => ':otherより後の日付にしてください。',
    'before' => ':otherより前の日付にしてください。',
    'labels' => [
        'forwarder' => [
            'etd' => 'ETD（出港予定日）',
            'eta' => 'ETA（到着予定日）',
        ],
        'export_cert' => [
            'issue_ec_date' => 'EC発行日',
            'ec_expiry_date' => 'EC有効期限',
        ],
    ],
];
