<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Ocr\ManualDriver;
use App\Services\Ocr\OcrDriver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        // Scan & Fill: no OCR service yet (PLAN.md 5.2), so values are typed.
        $this->app->bind(OcrDriver::class, ManualDriver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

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
}
