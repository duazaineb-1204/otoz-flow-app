<?php

// Why a stage field can't be changed right now (StageFields::lockReason).
return [
    'car_closed' => 'This car is closed, so its stages can no longer change.',
    'identity' => 'Change this with Edit identity.',
    'stage_done' => 'This stage is completed. Ask an admin to reopen it to change it.',
    'stage_locked' => 'This stage is not open yet. Complete the current stage first.',
    'stage_skipped' => 'This stage does not apply to this car.',
    'not_fully_paid' => 'BL Release opens once Finance is fully paid.',
    'japan_side_first' => 'The Pakistan side opens once the Japan side is done.',
    'inspection_decided' => 'Fixed once repair or re-auction is chosen.',
    'payment_by_hand' => 'Set the payment with Set by hand, which records the reason.',
    'hidden' => 'This field does not apply right now.',
];
