<?php

namespace App\Providers;

use App\Models\User;
use App\Services\DocumentReader\ClaudeReader;
use App\Services\DocumentReader\DocumentReader;
use App\Services\DocumentReader\FakeReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scan & Fill (PLAN.md 5.2): OCR_DRIVER=claude reads with the Claude
        // API; fake returns fixed sample values and never calls anything.
        $this->app->bind(DocumentReader::class, fn () => match (config('services.document_reader.driver')) {
            'fake' => new FakeReader,
            default => new ClaudeReader(config('services.anthropic.key'), config('services.anthropic.model')),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        self::enforceProductionSafety();

        // Email safety (PLAN.md 4.5): outside production every email goes to
        // one safe address, or only to the log when none is set.
        if (! $this->app->isProduction()) {
            $safe = config('flow.mail_safe_to');
            $safe ? Mail::alwaysTo($safe) : config(['mail.default' => 'log']);
        }

        // Reference lists (Account > Lists) are edited by active admins only.
        Gate::define('manage-lookups', fn (User $user) => $user->isActiveAdmin());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Never show debug pages in production, even if APP_DEBUG was left on
     * (DECISIONS.md D3): error pages would expose code and settings.
     */
    public static function enforceProductionSafety(): void
    {
        if (app()->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
            Log::warning('APP_DEBUG was on in production and has been switched off.');
        }
    }
}
