<?php

use App\Models\User;
use App\Services\Navigation\NavigationBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\PendingAwaitablePage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->in('Feature');

pest()->browser()->inChrome();
pest()->browser()->timeout(30000);

/*
|--------------------------------------------------------------------------
| Browser Tests
|--------------------------------------------------------------------------
|
| Browser tests live in tests/Feature/Browser and are auto-detected by
| pestphp/pest-plugin-browser. The plugin boots Playwright and the
| built-in HTTP server automatically when a test calls visit().
|
| We configure Playwright to use the local Chrome installation via the
| channel option instead of downloading bundled Chromium.
|
| Pages always load the built assets (public/build, from `npm run build`),
| never the Vite dev server: a leftover public/hot file would otherwise
| point every page at a server that may not be running.
|
| Each visit() opens a fresh browser context without the login cookie, so
| after loginThroughBrowser() stay on the returned page and navigate().
|
*/

pest()->group('browser')
    ->beforeEach(fn () => Vite::useHotFile(storage_path('framework/testing/browser-tests-use-built-assets.hot')))
    ->in('Feature/Browser');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Log in through the real login form and land on the user's role home (the
 * same page LoginResponse sends them to), with the sidebar rendered and no
 * JavaScript errors. Browser assertions retry until the browser timeout, so
 * no fixed waits are needed.
 *
 * The test opens the login page itself, as its own statement:
 *
 *     $page = visit('/login');
 *     loginThroughBrowser($page, $user)->navigate('/rooms');
 *
 * The browser plugin only starts Playwright for a test whose closure calls
 * visit() preceded by whitespace, so the call cannot hide in this helper or
 * sit directly inside its argument list.
 */
function loginThroughBrowser(PendingAwaitablePage $loginPage, User $user, string $password = 'password'): AwaitableWebpage
{
    $homePath = (string) parse_url(app(NavigationBuilder::class)->homeFor($user), PHP_URL_PATH);

    return $loginPage
        ->type('email', $user->email)
        ->type('password', $password)
        ->press('Log in')
        ->assertPathIs($homePath)
        ->assertPresent('[data-testid="nav-link-home"]')
        ->assertNoJavaScriptErrors();
}

/**
 * Run the callback as a role that row-level security actually applies to.
 * The test connection is usually a superuser, which bypasses every policy,
 * so isolation assertions made without this helper prove nothing.
 */
function withRlsRuntimeRole(callable $callback): mixed
{
    $role = DB::selectOne(<<<'SQL'
        SELECT rolname
        FROM pg_roles
        WHERE NOT rolsuper
            AND NOT rolbypassrls
            AND has_table_privilege(rolname, 'public.public_api_quotes', 'SELECT')
            AND has_table_privilege(rolname, 'public.overbooking_allowances', 'SELECT')
            AND has_table_privilege(rolname, 'public.supplier_input_vat_invoices', 'SELECT')
            AND has_table_privilege(rolname, 'public.guests', 'SELECT')
        ORDER BY CASE WHEN rolname = 'hotel_app' THEN 0 ELSE 1 END, rolname
        LIMIT 1
        SQL);

    if (! is_object($role) || ! is_string($role->rolname ?? null)) {
        test()->markTestSkipped('No non-BYPASSRLS runtime role has access to the tenant-scoped tables.');
    }

    $roleName = str_replace('"', '""', $role->rolname);
    DB::statement('SET LOCAL ROLE "'.$roleName.'"');

    try {
        return $callback();
    } finally {
        DB::statement('RESET ROLE');
    }
}
