<?php

use App\Models\Car;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('lists cancelled, re-auctioned, open-claim, tax-doc, completed and archived cars', function () {
    $user = User::factory()->create();
    $cancelled = Car::factory()->create(['lifecycle_status' => 'cancelled', 'cancel_reason' => 'duplicate_folder', 'cancelled_at_stage' => 1, 'archived_at' => now()]);
    $sold = Car::factory()->create(['lifecycle_status' => 'partially_completed', 'archived_at' => now()]);
    $sold->reauctionRecords()->create(['status' => 'completed', 'sale_method' => 'local_sale', 'buyer_name' => 'Tokyo Cars',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY', 'sale_price' => 700000, 'sale_currency' => 'JPY',
        'profit_loss' => -150000, 'profit_loss_currency' => 'JPY']);
    $old = Car::factory()->create(['purchase_date' => now()->subDays(250)]);
    Document::factory()->for($old)->type('auction_document')->create();
    $fully = Car::factory()->create(['lifecycle_status' => 'fully_completed', 'archived_at' => now()]);

    $this->actingAs($user)->get(route('outcomes'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('outcomes/Index')
            ->where('cancelled.0.id', $cancelled->id)
            ->where('cancelled.0.stage', 'data_entry')
            ->where('cancelled.0.releasable', true)
            ->where('reauction.0.profitLoss.amount', '-150000.00')
            ->where('openClaims.0.id', $sold->id)
            ->where('openClaims.0.pending', ['recycle', 'delay', 'rebate'])
            ->has('taxDocs', 1)
            ->where('taxDocs.0.missing', ['export_certificate'])
            ->where('fully.0.id', $fully->id)
            ->has('archive', 3));
});
