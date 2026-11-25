<?php

// キャンセル、キャンセル解除、社内請求（App\Actions\Cars\Lifecycle, UpdateClaim）。
return [
    'cannot_cancel' => 'キャンセルできるのは稼働中で、車両購入からフォワーダーまでの車両だけです。',
    'cannot_release' => 'このキャンセルは解除できません。',
    'claims_closed' => '請求は「完了」ステージ、または一部完了の車両で扱います。',
    'no_shaken' => 'この車両には車検がないため、車検還付請求はありません。',
];
