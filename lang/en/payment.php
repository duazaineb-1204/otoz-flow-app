<?php

// Payment set by hand (App\Actions\Finance\SetPaymentByHand).
return [
    'not_open' => 'The payment can be set only while the car is in Finance.',
    'nothing_to_reverse' => 'There is no payment to reverse, or a reversal is already open.',
    'no_open_reversal' => 'There is no open reversal to resolve.',
    'car_closed' => 'Payments can be changed only while the car is active.',
];
