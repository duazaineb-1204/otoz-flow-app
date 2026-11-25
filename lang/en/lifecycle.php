<?php

// Cancel, release and internal claims (App\Actions\Cars\Lifecycle, UpdateClaim).
return [
    'cannot_cancel' => 'A car can be cancelled only while active, from Car Sale to Forwarder.',
    'cannot_release' => 'This cancellation cannot be released.',
    'claims_closed' => 'Claims are worked at Completed, or while the car is Partially Completed.',
    'no_shaken' => 'This car had no shaken, so there is no shaken claim.',
];
