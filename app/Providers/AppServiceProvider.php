<?php

namespace App\Providers;

use App\Models\Team;
use App\Observers\TeamObserver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureErrorPages();
        Team::observe(TeamObserver::class);
    }

    /**
     * Spec 001, R10: 403, 404 and 500 render the Inertia page errors/Error with their HTTP code.
     * The page gets only the status, so a resource from another team and one that does not exist
     * get the same response (D-073), and so do a team the user is not a member of and one that
     * does not exist (D-105). In local and testing Laravel's own response, with the trace, is kept.
     */
    protected function configureErrorPages(): void
    {
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response): ?ExceptionResponse {
            if (app()->environment(['local', 'testing'])) {
                return null;
            }

            // A client that asked for JSON (Fortify and passkey endpoints) keeps Laravel's JSON
            // error. Inertia visits send "Accept: text/html", so they never get here; the
            // X-Inertia check is only a backstop.
            if ($response->request->expectsJson() && ! $response->request->hasHeader('X-Inertia')) {
                return null;
            }

            return match ($response->statusCode()) {
                403, 404 => $response->render('errors/Error', ['status' => $response->statusCode()])
                    ->withSharedData(),
                500 => $this->renderServerError($response),
                default => null,
            };
        });
    }

    /**
     * The 500 page gets the status only, so it does not depend on share() or the database. Not
     * calling withSharedData() is not enough: when the exception is thrown inside a route,
     * HandleInertiaRequests has already shared its (lazy) props, so they are flushed first.
     */
    protected function renderServerError(ExceptionResponse $response): ExceptionResponse
    {
        Inertia::flushShared();

        return $response->render('errors/Error', ['status' => 500]);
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
