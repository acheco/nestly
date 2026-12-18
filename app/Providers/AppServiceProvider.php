<?php

namespace App\Providers;

use App\Models\Team;
use App\Observers\TeamObserver;
use App\Support\Currencies;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Authentication screens only a guest can open. A 419 sends a guest back to them, and a
     * signed-in user never, since they would redirect and spend the notice (D-104, D-107).
     */
    private const GUEST_ONLY_AUTH_ROUTES = ['login', 'register', 'password.request', 'password.reset', 'two-factor.login'];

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
        Currencies::assertConfigured();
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
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response): ExceptionResponse|Response|null {
            // A client that asked for JSON (Fortify and passkey endpoints) keeps Laravel's JSON
            // error. Inertia visits send "Accept: text/html", so they never get here; the
            // X-Inertia check is only a backstop.
            if ($response->request->expectsJson() && ! $response->request->hasHeader('X-Inertia')) {
                return null;
            }

            // A 419 has no trace to show, so it redirects in every environment.
            if ($response->statusCode() === 419) {
                return $this->redirectAfterExpiredSession($response->request);
            }

            if (app()->environment(['local', 'testing'])) {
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
     * Spec 001, R10 (D-104, D-107): a 419 shows no error page. It redirects with the session-expired
     * notice, inline (status) when it ends on an authentication screen and as a toast when it ends
     * on an app screen. "Back" is used only when it stays on this host and still works after the
     * session expired; otherwise a guest goes to the login and a signed-in user to their home.
     * A guest is never sent back to an app screen: it would bounce to the login, and the flashed
     * notice would be spent on the way. 303, because Inertia's middleware never sees this response.
     */
    protected function redirectAfterExpiredSession(Request $request): RedirectResponse
    {
        $message = __('Your session has expired. Please try again.');
        [$previousUrl, $previousRoute] = $this->previousOnThisHost($request);
        $user = $request->user();

        if ($user === null) {
            // The two-factor challenge only works while the session still holds login.id.
            $canGoBack = $previousRoute === 'two-factor.login'
                ? $request->session()->has('login.id')
                : in_array($previousRoute, self::GUEST_ONLY_AUTH_ROUTES, true);

            return ($canGoBack ? redirect()->to((string) $previousUrl, 303) : redirect()->route('login', [], 303))
                ->with('status', $message);
        }

        if (in_array($previousRoute, ['password.confirm', 'verification.notice'], true)) {
            return redirect()->to((string) $previousUrl, 303)->with('status', $message);
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => $message]);

        // No previous page, another host, or a guest-only screen (which would redirect a signed-in
        // user and spend the toast): the toast goes straight to the user's home.
        if ($previousRoute === null || in_array($previousRoute, self::GUEST_ONLY_AUTH_ROUTES, true)) {
            return redirect()->route('dashboard', ['current_team' => $user->homeTeam()->slug], 303);
        }

        return redirect()->to((string) $previousUrl, 303);
    }

    /**
     * The previous URL and its route name, only when it is on this host and matches a GET route.
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function previousOnThisHost(Request $request): array
    {
        $previous = $request->headers->get('referer') ?: ($request->hasSession() ? $request->session()->previousUrl() : null);

        if (! is_string($previous) || parse_url($previous, PHP_URL_HOST) !== $request->getHost()) {
            return [null, null];
        }

        try {
            $route = Route::getRoutes()->match(Request::create($previous, 'GET'));
        } catch (HttpExceptionInterface) {
            return [null, null];
        }

        return [$previous, $route->getName()];
    }

    /**
     * The 500 page gets the status only, so it does not depend on share() or the database. Not
     * calling withSharedData() is not enough: when the exception is thrown inside a route,
     * HandleInertiaRequests has already shared its (lazy) props, so they are flushed first.
     *
     * The page is rendered here rather than by Inertia after the callback returns, so a failure
     * while rendering it (a missing Vite manifest, a broken root view) can be caught. Spec 001,
     * R10: it then falls back to a static view that needs no assets, shared data or database.
     */
    protected function renderServerError(ExceptionResponse $response): Response
    {
        Inertia::flushShared();

        try {
            return $response->render('errors/Error', ['status' => 500])->toResponse($response->request);
        } catch (Throwable $e) {
            report($e);

            return response()->view('errors.500-static', status: 500);
        }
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
