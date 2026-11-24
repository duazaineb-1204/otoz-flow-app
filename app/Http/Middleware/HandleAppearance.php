<?php

namespace App\Http\Middleware;

use App\Support\Preferences;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the language and theme before the page renders, so the first
 * paint already has the right <html lang> and light/dark class.
 */
class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $preferences = Preferences::for($request);

        App::setLocale($preferences['locale']);
        View::share('appearance', $preferences['theme']);

        return $next($request);
    }
}
