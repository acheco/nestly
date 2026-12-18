<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;

// Spec 001, R12 (D-095): every interactive element shows the primary focus ring when it gets the
// keyboard focus, and with prefers-reduced-motion: reduce the toasts and the panels (Más, the
// dialogs) open and close without animation. What these tests cannot measure (how the ring
// looks, whether a container clips it) is in the task's manual checklist.

const FOCUS_RING_COLOR = 'rgb(61, 107, 238)';

/**
 * Tabs through the page from the start until the focus goes back to the body or to an element
 * already visited, and returns what each focused element looked like.
 *
 * @return list<array{label: string, animationTimedOut: bool, outlineStyle: string, outlineWidth: string, outlineColor: string, keys: list<string>}>
 */
function tabThroughPage(mixed $page, array $keySelectors, int $limit = 60): array
{
    $selectors = json_encode($keySelectors);
    $visited = [];

    // The walk starts where the page leaves the focus: on the body, or on an autofocused field
    // (the login email). That element counts as the first one visited; Tab then goes on from it,
    // so elements before an autofocused field in the DOM (the login logo and passkey button) are
    // not visited.
    for ($presses = 0; $presses <= $limit; $presses++) {
        if ($presses > 0 || $page->script('() => document.activeElement === document.body')) {
            pressKey($page, 'Tab');
        }

        $focused = $page->script(<<<JS
            async () => {
                const element = document.activeElement;

                if (!element || element === document.body || element === document.documentElement) {
                    return { end: true };
                }

                if (element.dataset.a11yVisited) {
                    return { end: true };
                }

                element.dataset.a11yVisited = 'true';
                const label = element.tagName.toLowerCase()
                    + (element.id ? '#' + element.id : '')
                    + (element.dataset.test ? '[data-test="' + element.dataset.test + '"]' : '')
                    + ' "' + (element.textContent || element.getAttribute('aria-label') || '').trim().slice(0, 30) + '"';

                // Buttons have transition-all, so the outline colour fades in: read the end state.
                // Only finite animations, and at most 2 s: the walk must never hang on one. If the
                // limit is hit, the element is reported instead of being read mid-animation.
                const finished = Promise.all(element.getAnimations()
                    .filter((animation) => animation.effect?.getComputedTiming().endTime !== Infinity)
                    .map((animation) => animation.finished)).then(() => true, () => true);
                const limit = new Promise((resolve) => setTimeout(() => resolve(false), 2000));
                const settled = await Promise.race([finished, limit]);

                const style = getComputedStyle(element);

                return {
                    end: false,
                    label,
                    animationTimedOut: !settled,
                    outlineStyle: style.outlineStyle,
                    outlineWidth: style.outlineWidth,
                    outlineColor: style.outlineColor,
                    keys: {$selectors}.filter((selector) => element.matches(selector)),
                };
            }
        JS);

        if ($focused['end']) {
            break;
        }

        $visited[] = $focused;
    }

    return $visited;
}

/**
 * The longest animation or transition duration, in milliseconds, of the element matching the selector.
 */
function longestMotionMs(mixed $page, string $selector): float
{
    return (float) $page->script(<<<JS
        () => {
            const style = getComputedStyle(document.querySelector('{$selector}'));
            const toMs = (value) => value.trim().endsWith('ms') ? parseFloat(value) : parseFloat(value) * 1000;
            const durations = [...style.animationDuration.split(','), ...style.transitionDuration.split(',')];

            return Math.max(...durations.map(toMs));
        }
    JS);
}

/**
 * @param  list<array{label: string, animationTimedOut: bool, outlineStyle: string, outlineWidth: string, outlineColor: string, keys: list<string>}>  $visited
 * @param  list<string>  $keySelectors
 */
function assertFocusRingOnEveryElement(array $visited, array $keySelectors, int $minimum): void
{
    expect(count($visited))->toBeGreaterThanOrEqual($minimum, 'Tab visited fewer elements than the minimum.');

    $reached = array_unique(array_merge(...array_column($visited, 'keys')));
    expect(array_values(array_diff($keySelectors, $reached)))->toBe([], 'Tab did not reach every key element.');

    foreach ($visited as $element) {
        expect($element['animationTimedOut'])->toBeFalse("{$element['label']} still had an animation running after 2 s.")
            ->and($element['outlineStyle'])->toBe('solid', "{$element['label']} has no solid outline.")
            ->and((float) $element['outlineWidth'])->toBeGreaterThanOrEqual(2, "{$element['label']} has an outline thinner than 2px.")
            ->and($element['outlineColor'])->toBe(FOCUS_RING_COLOR, "{$element['label']} has an outline that is not primary.");
    }
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->create(['name' => 'Familia']);
    $this->team->members()->attach($this->user, ['role' => TeamRole::Owner->value]);
    $this->user->forceFill(['current_team_id' => $this->team->id])->save();
    // Same reason as in NavigationTest: the browser server shares this instance.
    $this->user->unsetRelation('currentTeam');
});

it('shows the focus ring on every element of the login', function () {
    $keys = ['#email', '#password', '#remember', '[data-test="login-button"]', '[data-test="register-link"]'];
    $page = visit(route('login'))->resize(1280, 900);

    assertFocusRingOnEveryElement(tabThroughPage($page, $keys), $keys, minimum: 5);
    $page->assertNoJavaScriptErrors();
});

it('shows the focus ring on every element of Inicio', function () {
    $this->actingAs($this->user);
    $keys = ['[data-test="team-switcher-trigger"]', '[data-test="nav-main-entry"]', '[data-test="sidebar-menu-button"]'];
    $page = visit(route('dashboard', $this->team))->resize(1280, 900);

    assertFocusRingOnEveryElement(tabThroughPage($page, $keys), $keys, minimum: 4);
    $page->assertNoJavaScriptErrors();
});

it('shows the focus ring on every element of the profile settings', function () {
    $this->actingAs($this->user);
    $keys = ['#name', '#email', '[data-test="update-profile-button"]', '[data-test="sidebar-menu-button"]'];
    $page = visit(route('profile.edit'))->resize(1280, 900);

    assertFocusRingOnEveryElement(tabThroughPage($page, $keys), $keys, minimum: 5);
    $page->assertNoJavaScriptErrors();
});

dataset('motion preferences', [
    // With the preference, nothing moves (0.01 ms is the reduced duration).
    'reduce' => ['reduce', fn (float $longest) => expect($longest)->toBeLessThanOrEqual(0.01)],
    // Control: without it, the same measure sees a real animation (the shortest, the overlays' fade,
    // is 150 ms), so the test can fail. Above 0.01 ms on purpose: a reduced-motion rule applied to
    // everyone would otherwise pass.
    'no preference' => ['no-preference', fn (float $longest) => expect($longest)->toBeGreaterThanOrEqual(100)],
]);

it('opens Más without animation when motion is reduced', function (string $preference, Closure $check) {
    $this->actingAs($this->user);
    $page = visit(route('dashboard', $this->team), ['reducedMotion' => $preference])->resize(767, 900);

    $page->click('[data-test="bottom-nav-more"]')->assertVisible('[data-slot="sheet-content"]');

    $check(longestMotionMs($page, '[data-slot="sheet-content"]'));
    $check(longestMotionMs($page, '[data-slot="sheet-overlay"]'));
    $page->assertNoJavaScriptErrors();
})->with('motion preferences');

it('opens a dialog without animation when motion is reduced', function (string $preference, Closure $check) {
    $this->actingAs($this->user);
    $page = visit(route('teams.index'), ['reducedMotion' => $preference])->resize(1280, 900);

    $page->click('[data-test="teams-new-team-button"]')->assertVisible('[data-slot="dialog-content"]');

    $check(longestMotionMs($page, '[data-slot="dialog-content"]'));
    $check(longestMotionMs($page, '[data-slot="dialog-overlay"]'));
    $page->assertNoJavaScriptErrors();
})->with('motion preferences');

it('shows a toast without animation when motion is reduced', function (string $preference, Closure $check) {
    $this->actingAs($this->user);
    $page = visit('/dev/showcase', ['reducedMotion' => $preference])->resize(1280, 900);

    $page->click('[data-test="toast-success"]')->assertVisible('[data-sonner-toast]');

    $check(longestMotionMs($page, '[data-sonner-toast]'));
    $page->assertNoJavaScriptErrors();
})->with('motion preferences');
