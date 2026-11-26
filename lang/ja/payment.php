<?php

// 入金状況の手動設定（App\Actions\Finance\SetPaymentByHand）。
return [
    'not_open' => '入金状況は車両が入金確認のときだけ設定できます。',
    'nothing_to_reverse' => '取り消す入金がないか、すでに未解決の取消があります。',
    'no_open_reversal' => '解決する未解決の取消はありません。',
    'car_closed' => '入金は稼働中の車両でのみ変更できます。',
];
