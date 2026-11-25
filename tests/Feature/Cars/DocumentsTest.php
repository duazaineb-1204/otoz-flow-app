<?php

use App\Actions\Cars\CreateCar;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Document;
use App\Models\Make;
use App\Models\User;
use App\Services\Flow\CarStateBuilder;
use App\Services\Flow\StageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->car = app(CreateCar::class)->handle([
        'folder_no' => '26-995', 'reference_no' => 'REF-1', 'purchase_date' => '2026-11-01',
        'make_id' => Make::factory()->create()->id, 'chassis_no' => 'NHP10-9951234',
        'purchase_price' => 850000, 'purchase_currency' => 'JPY',
    ], $this->user);
});

function uploadDoc(string $type, array $files, array $extra = [])
{
    return test()->actingAs(test()->user)
        ->from(route('board', ['car' => test()->car->id]))
        ->post(route('cars.documents.store', test()->car), ['type' => $type, 'files' => $files, ...$extra]);
}

function pdf(string $name = 'ec.pdf', string $content = 'one'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$content}\n%%EOF");
}

describe('uploading', function () {
    it('stores the file privately with its hash, and the rules see it', function () {
        uploadDoc('export_certificate', [pdf()])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('toast.key', 'documents.toast.uploaded');

        $doc = Document::sole();
        expect($doc->only('type', 'disk', 'original_name', 'mime', 'version', 'uploaded_by'))->toBe([
            'type' => 'export_certificate', 'disk' => 'local', 'original_name' => 'ec.pdf',
            'mime' => 'application/pdf', 'version' => 1, 'uploaded_by' => $this->user->id,
        ])
            ->and($doc->sha256)->toBe(hash('sha256', "%PDF-1.4\none\n%%EOF"))
            ->and($doc->path)->toStartWith("cars/{$this->car->id}/");
        Storage::disk('local')->assertExists($doc->path);

        expect(CarStateBuilder::for($this->car->fresh(CarStateBuilder::RELATIONS))->hasDocument('export_certificate'))->toBeTrue()
            ->and(ActivityLog::where('type', 'document')->sole()->only('field', 'new_value', 'message'))
            ->toBe(['field' => 'document.uploaded', 'new_value' => 'export_certificate', 'message' => 'ec.pdf']);
    });

    it('refuses svg, unknown types, too many files and oversize files', function () {
        uploadDoc('export_certificate', [UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])
            ->assertSessionHasErrors('files.0');
        uploadDoc('passport', [pdf()])->assertSessionHasErrors('type');
        uploadDoc('export_certificate', [pdf('a.pdf', 'a'), pdf('b.pdf', 'b')])->assertSessionHasErrors('files');
        uploadDoc('export_certificate', [UploadedFile::fake()->create('big.pdf', 30721, 'application/pdf')])->assertSessionHasErrors('files.0');

        expect(Document::count())->toBe(0);
    });

    it('needs confirmation to replace, then removes the old file', function () {
        uploadDoc('export_certificate', [pdf('old.pdf', 'old')]);
        $old = Document::sole();

        uploadDoc('export_certificate', [pdf('new.pdf', 'new')])
            ->assertSessionHasErrors(['replace' => __('documents.confirm_replace')]);

        uploadDoc('export_certificate', [pdf('new.pdf', 'new')], ['replace' => true])->assertSessionHasNoErrors();

        expect(Document::sole()->original_name)->toBe('new.pdf');
        Storage::disk('local')->assertMissing($old->path);
    });

    it('keeps every Copy BL version', function () {
        uploadDoc('copy_bl', [pdf('v1.pdf', 'v1')]);
        uploadDoc('copy_bl', [pdf('v2.pdf', 'v2')])->assertSessionHasNoErrors();

        expect(Document::orderBy('version')->pluck('version')->all())->toBe([1, 2]);
    });

    it('takes several yard photos at once', function () {
        uploadDoc('yard_pictures', [
            UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg', 20, 20),
        ])->assertSessionHasNoErrors();

        expect(Document::where('type', 'yard_pictures')->count())->toBe(2);
    });

    it('refuses the same file twice on a car, whatever the type', function () {
        uploadDoc('export_certificate', [pdf('ec.pdf', 'same')]);

        uploadDoc('english_ec', [pdf('copy.pdf', 'same')])
            ->assertSessionHasErrors(['files' => __('documents.duplicate', ['type' => __('documents.types.export_certificate')])]);

        expect(Document::count())->toBe(1);
    });

    it('marks the car as bought at an auction site for auction papers', function () {
        $this->car->forceFill(['purchase_source' => 'local_dealer'])->save();

        uploadDoc('auction_sheet', [pdf()]);

        expect($this->car->fresh()->purchase_source)->toBe('auction_site');
    });

    it('is refused for closed cars', function () {
        $this->car->forceFill(['lifecycle_status' => 'cancelled'])->save();

        uploadDoc('export_certificate', [pdf()])->assertForbidden();
    });
});

describe('viewing, deleting and the cover', function () {
    beforeEach(function () {
        uploadDoc('export_certificate', [pdf()]);
        $this->doc = Document::sole();
    });

    it('serves the file inline only to signed-in users, and only for its car', function () {
        $this->actingAs($this->user)->get(route('cars.documents.show', ['car' => $this->car, 'document' => $this->doc]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $other = Car::factory()->create();
        $this->actingAs($this->user)->get(route('cars.documents.show', ['car' => $other, 'document' => $this->doc]))->assertNotFound();

        auth()->logout();
        $this->get(route('cars.documents.show', ['car' => $this->car, 'document' => $this->doc]))->assertRedirect(route('login'));
    });

    it('deletes the file for good', function () {
        $this->actingAs($this->user)->delete(route('cars.documents.destroy', ['car' => $this->car, 'document' => $this->doc]))
            ->assertSessionHas('toast.key', 'documents.toast.deleted');

        expect(Document::count())->toBe(0);
        Storage::disk('local')->assertMissing($this->doc->path);
    });

    it('never deletes Copy BL', function () {
        uploadDoc('copy_bl', [pdf('bl.pdf', 'bl')]);
        $bl = Document::where('type', 'copy_bl')->sole();

        $this->actingAs($this->user)->delete(route('cars.documents.destroy', ['car' => $this->car, 'document' => $bl]))
            ->assertSessionHasErrors('document');
        expect($bl->fresh())->not->toBeNull();
    });

    it('makes one yard photo the cover', function () {
        uploadDoc('yard_pictures', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg', 30, 30)]);
        [$a, $b] = Document::where('type', 'yard_pictures')->orderBy('id')->get()->all();

        $cover = fn (Document $d) => $this->actingAs($this->user)
            ->post(route('cars.documents.cover', ['car' => $this->car, 'document' => $d]));

        $cover($a);
        $cover($b);
        expect($a->fresh()->is_cover)->toBeFalse()->and($b->fresh()->is_cover)->toBeTrue();

        $cover($this->doc)->assertSessionHasErrors('document');
    });
});

describe('rules and the drawer', function () {
    it('lets the Japan side mark AD and EC files as not applicable', function () {
        foreach (['car_sale', 'data_entry', 'inland'] as $stage) {
            $this->car->completions()->create(['stage' => $stage, 'completed_at' => now()]);
        }
        $rules = fn () => StageRules::for(CarStateBuilder::for($this->car->fresh(CarStateBuilder::RELATIONS)));
        expect($rules()->missing('export_cert'))->toContain('doc.auction_document', 'doc.export_certificate');

        $this->car->exportCert()->updateOrCreate([], ['ad_not_applicable' => true, 'ec_not_applicable' => true]);

        expect($rules()->missing('export_cert'))->not->toContain('doc.auction_document')
            ->and($rules()->missing('export_cert'))->not->toContain('doc.export_certificate');
    });

    it('flags important documents missing once the car reaches their stage', function () {
        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page->where('drawer.documents.missingImportant', []));

        foreach (['car_sale', 'data_entry', 'inland'] as $stage) {
            $this->car->completions()->create(['stage' => $stage, 'completed_at' => now()]);
        }

        $this->actingAs($this->user)->get(route('board', ['car' => $this->car->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('drawer.documents.missingImportant', ['auction_document'])
                ->where('drawer.documents.files.0.type', 'export_certificate')
                ->where('drawer.documents.coverUrl', null));
    })->with([fn () => uploadDoc('export_certificate', [pdf()])]);
});
