<?php

use App\Models\Car;
use App\Models\User;
use App\Services\DocumentReader\ClaudeReader;
use App\Services\DocumentReader\DocumentReader;
use App\Services\DocumentReader\DocumentReaderException;
use App\Services\DocumentReader\FakeReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// phpunit.xml sets OCR_DRIVER=fake: no test calls the Claude API.

function scanPdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('ec.pdf', "%PDF-1.4\nx");
}

it('shows Scan & Fill with the reader and the car’s saved values', function () {
    $user = User::factory()->create();
    $car = Car::factory()->create(['lot_no' => '40211']);

    $this->actingAs($user)->get(route('scan', ['car' => $car->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('scan/Index')
            ->where('driver', 'fake')
            ->where('car.id', $car->id)
            ->where('saved', fn ($saved) => $saved['car.lot_no']['value'] === '40211'));
});

it('returns the read values for the document type only, and saves nothing', function () {
    $user = User::factory()->create();
    $car = Car::factory()->create();

    $values = $this->actingAs($user)->postJson(route('scan.read'), ['car_id' => $car->id, 'type' => 'copy_bl', 'file' => scanPdf()])
        ->assertOk()
        ->assertJsonPath('error', null)
        ->json('values');

    expect(array_keys($values))->toBe(['forwarder.vessel_name', 'forwarder.etd', 'forwarder.eta'])
        ->and($values['forwarder.vessel_name']['value'])->toBe('Morning Celine')
        ->and($values['forwarder.eta']['confidence'])->toBe(0.55);

    expect($car->fresh()->forwarder)->toBeNull()
        ->and($car->documents()->count())->toBe(0);
});

it('checks the type, the file and the car', function () {
    $user = User::factory()->create();
    $car = Car::factory()->create();

    $this->actingAs($user)->postJson(route('scan.read'), ['car_id' => $car->id, 'type' => 'passport', 'file' => scanPdf()])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
    $this->actingAs($user)->postJson(route('scan.read'), [
        'car_id' => $car->id, 'type' => 'copy_bl', 'file' => UploadedFile::fake()->create('x.exe', 10),
    ])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->actingAs($user)->postJson(route('scan.read'), [
        'car_id' => $car->id, 'type' => 'copy_bl', 'file' => UploadedFile::fake()->create('big.pdf', config('flow.upload_max_kilobytes') + 1, 'application/pdf'),
    ])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->actingAs($user)->postJson(route('scan.read'), ['type' => 'copy_bl', 'file' => scanPdf()])
        ->assertUnprocessable()->assertJsonValidationErrors('car_id');
});

it('authorizes like a document upload to the car', function () {
    $user = User::factory()->create();
    $closed = Car::factory()->create();
    $closed->forceFill(['lifecycle_status' => Car::LIFECYCLE_CANCELLED])->save();

    $this->postJson(route('scan.read'), ['car_id' => $closed->id, 'type' => 'copy_bl', 'file' => scanPdf()])->assertUnauthorized();
    $this->actingAs($user)->postJson(route('scan.read'), ['car_id' => $closed->id, 'type' => 'copy_bl', 'file' => scanPdf()])
        ->assertForbidden();
});

it('says why reading failed, without calling the API when the key is missing', function () {
    config(['services.document_reader.driver' => 'claude', 'services.anthropic.key' => '']);
    $user = User::factory()->create();
    $car = Car::factory()->create();

    $this->actingAs($user)->postJson(route('scan.read'), ['car_id' => $car->id, 'type' => 'copy_bl', 'file' => scanPdf()])
        ->assertUnprocessable()
        ->assertExactJson(['values' => [], 'error' => DocumentReaderException::NOT_CONFIGURED]);
});

it('keeps only known fields, real dates and confidence between 0 and 1 from Claude’s answer', function () {
    $reader = new class('test-key', null) extends ClaudeReader
    {
        protected function ask(UploadedFile $file, string $type, array $fields): string
        {
            return json_encode(['fields' => [
                ['key' => 'forwarder.vessel_name', 'value' => ' Glovis Summit ', 'confidence' => 1.4],
                ['key' => 'forwarder.etd', 'value' => '2026-02-30', 'confidence' => 0.9],
                ['key' => 'forwarder.eta', 'value' => '2026-12-24', 'confidence' => 0.42],
                ['key' => 'car.lot_no', 'value' => '999', 'confidence' => 0.9],
                ['key' => 'forwarder.vessel_name', 'value' => 'Second', 'confidence' => 0.9],
            ]]);
        }
    };

    $values = $reader->read(scanPdf(), 'copy_bl', ['forwarder.vessel_name' => 'text', 'forwarder.etd' => 'date', 'forwarder.eta' => 'date']);

    expect($values)->toBe([
        'forwarder.vessel_name' => ['value' => 'Glovis Summit', 'confidence' => 1.0],
        'forwarder.eta' => ['value' => '2026-12-24', 'confidence' => 0.42],
    ]);
});

it('turns an API failure into a reason and never logs the key or the document', function () {
    Log::spy();
    $reader = new ClaudeReader('sk-ant-secret-test-key', 'claude-opus-5-5');
    // Point the SDK at a closed local port so no request leaves the machine.
    putenv('ANTHROPIC_BASE_URL=http://127.0.0.1:9');

    try {
        $reader->read(UploadedFile::fake()->createWithContent('bl.pdf', "%PDF-1.4\nCONSIGNEE SECRET NAME"), 'copy_bl', ['forwarder.vessel_name' => 'text']);
        $this->fail('expected a reader exception');
    } catch (DocumentReaderException $e) {
        expect($e->reason)->toBe(DocumentReaderException::UNAVAILABLE);
    } finally {
        putenv('ANTHROPIC_BASE_URL');
    }

    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) {
        $logged = $message.json_encode($context);

        return ! str_contains($logged, 'sk-ant-secret-test-key') && ! str_contains($logged, 'CONSIGNEE');
    });
});

it('binds the fake reader in tests', function () {
    expect(app(DocumentReader::class))->toBeInstanceOf(FakeReader::class);
});
