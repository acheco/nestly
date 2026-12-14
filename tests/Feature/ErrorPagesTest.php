<?php

use App\Enums\TeamRole;
use App\Enums\TransactionType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Account;
use App\Models\Team;
use App\Models\Transaction;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\AssertionFailedError;

// Spec 001, R10: 403, 404 and 500 render the Inertia page errors/Error and keep their HTTP code.
// D-073: a resource from another team gets the same response as one that does not exist. The
// error pages are off in local and testing, so most tests force the environment to production.

beforeEach(function () {
    // Without the Vite tags the page renders whether or not public/build has the new page.
    $this->withoutVite();

    // Laravel skips the CSRF check only while the environment is "testing". Forcing production
    // would turn every DELETE into a 419, so the check is switched off by hand.
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->team = Team::factory()->create();
    $this->owner = teamUser($this->team, TeamRole::Owner);
    $this->owner->forceFill(['current_team_id' => $this->team->id])->save();

    $this->foreignTeam = Team::factory()->create();
    $foreignOwner = teamUser($this->foreignTeam, TeamRole::Owner);
    $foreignAccount = Account::factory()->create([
        'team_id' => $this->foreignTeam->id,
        'initial_balance' => '500.00',
    ]);
    $this->foreignTransaction = recordExpense($this->foreignTeam, $foreignAccount, $foreignOwner);
    $this->foreignAccount = $foreignAccount;
});

function useProductionErrorPages(): void
{
    app()->detectEnvironment(fn (): string => 'production');
}

/**
 * @return array<string, mixed>
 */
function errorPage(TestResponse $response): array
{
    // Fails with "Not a valid Inertia response." when the response is not an Inertia page.
    AssertableInertia::fromTestResponse($response);

    return json_decode((string) json_encode($response->viewData('page')), true);
}

// D-105: a team the actor does not belong to gets the same 404 as a slug that does not exist.
// With the foreign slug, the three routes get their 404 from EnsureTeamMembership. With the
// missing slug, accounts.index and teams.edit fail earlier, in the route binding, and dashboard
// (which does not bind Team) gets its 404 from EnsureTeamMembership. errors/Error derives its
// title and text from the status prop alone, so equal props mean equal text.
it('renders the same 404 for a foreign team and for a team that does not exist', function (string $routeName, string $parameter) {
    useProductionErrorPages();
    $this->actingAs($this->owner);

    $foreign = $this->get(route($routeName, [$parameter => $this->foreignTeam->slug]));
    $missing = $this->get(route($routeName, [$parameter => 'no-such-team-'.Str::random(8)]));

    $foreign->assertNotFound();
    $missing->assertNotFound();

    $foreignPage = errorPage($foreign);
    $missingPage = errorPage($missing);

    expect($foreignPage['component'])->toBe('errors/Error')
        ->and($foreignPage['props']['status'])->toBe(404)
        ->and($foreignPage['props']['auth']['user']['id'])->toBe($this->owner->id)
        ->and($missingPage['component'])->toBe($foreignPage['component'])
        ->and($missingPage['props'])->toEqual($foreignPage['props']);
})->with([
    'dashboard' => ['dashboard', 'current_team'],
    'accounts.index' => ['accounts.index', 'current_team'],
    'teams.edit' => ['teams.edit', 'team'],
]);

// D-105: 403 is for a member whose role does not allow the action. A viewer cannot record
// transactions (constitution, permission matrix).
it('renders errors/Error with 403 for a member whose role does not allow the action', function () {
    useProductionErrorPages();

    $viewer = teamUser($this->team, TeamRole::Viewer);
    $account = Account::factory()->create([
        'team_id' => $this->team->id,
        'initial_balance' => '1000.00',
    ]);

    $response = $this->actingAs($viewer)->post(route('transactions.store', $this->team), [
        'account_id' => $account->id,
        'type' => TransactionType::Expense->value,
        'amount' => '50.00',
        'date' => '2026-09-15',
    ]);

    $response->assertForbidden();

    $page = errorPage($response);

    expect($page['component'])->toBe('errors/Error')
        ->and($page['props']['status'])->toBe(403)
        // Positive control for the 500 test: 403 carries the shared data.
        ->and($page['props']['auth']['user']['id'])->toBe($viewer->id)
        ->and(Transaction::where('team_id', $this->team->id)->count())->toBe(0)
        ->and($account->fresh()->current_balance)->toBe('1000.00');
});

it('renders errors/Error for a transaction that does not exist', function () {
    useProductionErrorPages();

    $this->actingAs($this->owner)
        ->delete(route('transactions.destroy', [$this->team, (string) Str::uuid()]))
        ->assertNotFound()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('errors/Error')
            ->where('status', 404));
});

it('answers an Inertia visit to a missing transaction with the errors/Error page as JSON', function () {
    useProductionErrorPages();

    $version = app(HandleInertiaRequests::class)->version(request());

    $this->actingAs($this->owner)
        ->delete(route('transactions.destroy', [$this->team, (string) Str::uuid()]), [], [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
        ])
        ->assertNotFound()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'errors/Error')
        ->assertJsonPath('props.status', 404);
});

it('keeps the JSON error response for a JSON request that is not an Inertia visit', function () {
    useProductionErrorPages();

    $response = $this->actingAs($this->owner)
        ->deleteJson(route('transactions.destroy', [$this->team, (string) Str::uuid()]));

    $response->assertNotFound()
        ->assertHeaderMissing('X-Inertia')
        ->assertJsonStructure(['message'])
        ->assertJsonMissingPath('component');
});

it('renders errors/Error for a URL that matches no route', function (bool $signedIn) {
    useProductionErrorPages();

    if ($signedIn) {
        $this->actingAs($this->owner);
    }

    // No route matches, so the web middleware never runs and the session is not loaded. In
    // production a signed-in visitor therefore gets the page without auth.user; the test does
    // not check it, because actingAs() sets the user on the guard directly and would hide that.
    $response = $this->get('/no-such-page-'.Str::random(8));

    $response->assertNotFound();

    $page = errorPage($response);

    expect($page['component'])->toBe('errors/Error')
        ->and($page['props']['status'])->toBe(404);
})->with([
    'as a guest' => false,
    'signed in' => true,
]);

it('renders the same 404 for a foreign transaction and for one that does not exist', function () {
    useProductionErrorPages();
    $this->actingAs($this->owner);

    $foreign = $this->delete(route('transactions.destroy', [$this->team, $this->foreignTransaction->id]));
    $missing = $this->delete(route('transactions.destroy', [$this->team, (string) Str::uuid()]));

    $this->assertModelExists($this->foreignTransaction);
    expect(Transaction::find($this->foreignTransaction->id)?->amount)->toBe('100.00')
        ->and($this->foreignAccount->fresh()->current_balance)->toBe('400.00');

    $foreign->assertNotFound();
    $missing->assertNotFound();

    $foreignPage = errorPage($foreign);
    $missingPage = errorPage($missing);

    expect($foreignPage['component'])->toBe('errors/Error')
        ->and($foreignPage['props']['status'])->toBe(404)
        ->and($missingPage['component'])->toBe($foreignPage['component'])
        ->and($missingPage['props'])->toEqual($foreignPage['props']);
});

it('renders the 500 page with the status only, without the shared data', function () {
    useProductionErrorPages();

    Route::middleware('web')->get('/__error-pages-test/500', function () {
        throw new RuntimeException('Simulated failure.');
    });

    $response = $this->actingAs($this->owner)->get('/__error-pages-test/500');

    $response->assertInternalServerError();

    $page = errorPage($response);

    expect($page['component'])->toBe('errors/Error')
        ->and($page['props'])->toBe(['status' => 500]);
});

it('falls back to the static 500 view when the Inertia page cannot be rendered', function () {
    useProductionErrorPages();

    Route::middleware('web')->get('/__error-pages-test/500', function () {
        throw new RuntimeException('Simulated failure.');
    });

    // Breaks the Inertia root view, as a missing Vite manifest or a failing @fonts would.
    View::composer('app', function (): void {
        throw new RuntimeException('Root view failed.');
    });

    $response = $this->actingAs($this->owner)->get('/__error-pages-test/500');

    $response->assertInternalServerError()
        ->assertViewIs('errors.500-static')
        ->assertSee('Algo salió mal')
        ->assertSee('Inténtelo de nuevo dentro de unos minutos.')
        ->assertSee('Ir a Inicio')
        ->assertSee('href="/"', false);

    expect(fn () => AssertableInertia::fromTestResponse($response))->toThrow(AssertionFailedError::class);
});

it('renders the static 503 view in Spanish while the app is in maintenance', function () {
    // The array driver keeps maintenance mode in memory, so the test never writes storage/framework/down.
    config(['app.maintenance.driver' => 'array']);
    app()->maintenanceMode()->activate([]);

    $response = $this->get(route('login'));

    // Laravel's exception handler hands back the rendered view as a string, so assertViewIs()
    // cannot be used: the text and the inline R4 color identify the view.
    $response->assertServiceUnavailable()
        ->assertSee('lang="es"', false)
        ->assertSee('Servicio no disponible')
        ->assertSee('Inténtelo de nuevo dentro de unos minutos.')
        // An R4 color inline tells this view apart from the framework's errors::minimal.
        ->assertSee('#0E0F12', false);
});

it('keeps the default Laravel error response in testing', function () {
    $response = $this->actingAs($this->owner)
        ->delete(route('transactions.destroy', [$this->team, (string) Str::uuid()]));

    $response->assertNotFound();

    // Not an Inertia page: Laravel's own response, which shows the trace in local.
    expect(fn () => AssertableInertia::fromTestResponse($response))->toThrow(AssertionFailedError::class);
});
