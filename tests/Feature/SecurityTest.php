<?php

use App\Models\Car;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// Security review (DECISIONS.md D3).

/** Routes a guest may use: sign-in, password reset, invitations, health. */
const PUBLIC_ROUTES = [
    '/', 'login', 'logout', 'forgot-password', 'reset-password', 'reset-password/{token}',
    'two-factor-challenge', 'invite/{token}', 'up', 'health',
];

it('refuses guests on every other route', function () {
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        /** @var RouteDefinition $route */
        if (in_array($route->uri(), PUBLIC_ROUTES, true) || str_starts_with($route->uri(), '_')) {
            continue;
        }

        $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
        // A value each parameter's pattern accepts, so the route matches.
        $uri = '/'.preg_replace_callback('/\{([a-zA-Z_]+)\??\}/', function (array $m) use ($route) {
            $pattern = $route->wheres[$m[1]] ?? null;

            return match (true) {
                $pattern === null => '1',
                str_contains($pattern, '[\da-fA-F]{8}') || str_contains($pattern, 'a-f') => (string) Str::uuid(),
                str_contains($pattern, '|') => trim(explode('|', $pattern)[0], '()'),
                default => '1',
            };
        }, $route->uri());

        $this->json($method, $uri)->assertStatus(401, "{$method} {$uri} let a guest through");
        $checked++;
    }

    expect($checked)->toBeGreaterThan(80);
});

it('does not serve the private documents disk directly', function () {
    expect(collect(Route::getRoutes())->contains(fn ($r) => str_starts_with($r->uri(), 'storage/')))->toBeFalse();
});

it('limits login attempts to five a minute per email and address', function () {
    User::factory()->create(['email' => 'aiko@example.test']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['email' => 'aiko@example.test', 'password' => 'wrong-'.$attempt]);
    }

    $this->post('/login', ['email' => 'aiko@example.test', 'password' => 'wrong-6'])->assertTooManyRequests();
});

it('limits Copilot questions to thirty a minute', function () {
    $user = User::factory()->create();

    foreach (range(1, 30) as $n) {
        $this->actingAs($user)->postJson(route('copilot.ask'), ['question' => "hello {$n}"])->assertOk();
    }

    $this->actingAs($user)->postJson(route('copilot.ask'), ['question' => 'one more'])->assertTooManyRequests();
});

it('sends the browser protection headers', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('switches debug off in production even if APP_DEBUG is on', function () {
    Log::spy();
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true]);

    AppServiceProvider::enforceProductionSafety();

    expect(config('app.debug'))->toBeFalse();
    Log::shouldHaveReceived('warning')->once();
});

it('keeps workflow columns out of mass assignment', function () {
    $car = new Car(['folder_no' => '26-1', 'current_stage' => 9, 'lifecycle_status' => 'fully_completed', 'owner_id' => 1, 'created_by' => 1]);

    expect($car->current_stage)->toBeNull()
        ->and($car->lifecycle_status)->toBeNull()
        ->and($car->owner_id)->toBeNull()
        ->and($car->created_by)->toBeNull();
});

it('refuses a deactivated user who is still signed in', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['deactivated_at' => now()])->save();

    $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect();
    $this->assertGuest();
});
