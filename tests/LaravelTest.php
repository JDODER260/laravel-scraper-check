<?php

declare(strict_types=1);

namespace ScraperCheck\Laravel\Tests;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase;
use ScraperCheck\Laravel\Middleware;
use ScraperCheck\Laravel\ScraperCheckServiceProvider;
use ScraperCheck\ScraperCheck;
use ScraperCheck\Testing;

final class LaravelTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [ScraperCheckServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('scraper-check', [...$app['config']['scraper-check'] ?? [], ...Testing::settings()]);
        $app->extend(ScraperCheck::class, static fn (ScraperCheck $check): ScraperCheck => new ScraperCheck($check->settings, ask: Testing::provider()));
    }

    protected function defineRoutes($router): void
    {
        $router->middleware('web')->group(static function () use ($router): void {
            $router->get('/item/{n}', static fn (): string => 'the page');
            $router->post('/item/{n}', static fn (): string => 'posted');
            $router->get('/feed', static fn (): string => 'feed')->withoutMiddleware(Middleware::class);
            $router->get('/api/thing', static fn (): string => 'thing');
        });
    }

    private function ask(string $address, string $path = '/item/1', array $headers = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get("https://shop.example$path", [...Testing::BROWSER, 'X-Real-IP' => $address, ...$headers]);
    }

    private function pass(array $form = []): TestResponse
    {
        $body = http_build_query($form + ['cf-turnstile-response' => 'good', 'next' => '/item/1?a=1', 'why' => 'cloud']);

        return $this->call('POST', 'https://shop.example/are-you-human', [], [], [], $this->transformHeadersToServerVars([...Testing::BROWSER, 'X-Real-IP' => Testing::CLOUD, 'Content-Type' => 'application/x-www-form-urlencoded']), $body);
    }

    public function testAskedPassedAndNotAskedAgain(): void
    {
        $this->ask(Testing::HOME)->assertOk()->assertSee('the page');
        $asked = $this->ask(Testing::CLOUD, '/item/1?a=1&b=2');
        $asked->assertStatus(403)->assertSee('name="next" value="/item/1?a=1&amp;b=2"', false)->assertSee('action="/are-you-human"', false);
        self::assertStringContainsString('no-store', (string) $asked->headers->get('Cache-Control'));
        $this->pass(['cf-turnstile-response' => 'bad'])->assertStatus(403);
        $passed = $this->pass();
        $passed->assertStatus(303)->assertHeader('Location', '/item/1?a=1');
        self::assertMatchesRegularExpression('/^scraper_check_pass=v1\.[0-9a-f.]+;.*httponly/i', (string) $passed->headers->get('Set-Cookie'));
        $cookie = explode(';', (string) $passed->headers->get('Set-Cookie'))[0];
        $this->ask(Testing::CLOUD, headers: ['Cookie' => $cookie])->assertOk();
        $this->ask(Testing::CLOUD, '/are-you-human/style.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
        $this->ask(Testing::HOME, '/are-you-human?next=/x')->assertOk();
    }

    public function testWhatIsntAsked(): void
    {
        $this->ask(Testing::CLOUD, '/feed')->assertOk();
        $this->ask(Testing::CLOUD, '/api/thing')->assertOk();
        $this->actingAs((new User())->forceFill(['id' => 1]));
        $this->ask(Testing::CLOUD)->assertOk();
    }

    public function testTheVisitorsAddress(): void
    {
        $this->app['config']->set('scraper-check.address_header', '');
        \Illuminate\Http\Middleware\TrustProxies::at('127.0.0.1');
        $this->app[\Illuminate\Contracts\Http\Kernel::class]->pushMiddleware(\Illuminate\Http\Middleware\TrustProxies::class);
        $this->ask('', headers: ['X-Forwarded-For' => Testing::CLOUD])->assertStatus(403);
        $this->ask('', headers: ['X-Forwarded-For' => Testing::HOME])->assertOk();
    }

    public function testInertiaAndAPolicy(): void
    {
        $this->ask(Testing::CLOUD, '/item/1?a=1', ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://shop.example/item/1?a=1');
        Route::middleware([AddPolicy::class, 'web'])->get('/safe', static fn (): string => 'safe');
        self::assertStringContainsString("frame-src 'self' https://challenges.cloudflare.com", (string) $this->ask(Testing::CLOUD, '/safe')->headers->get('Content-Security-Policy'));
        $this->ask(Testing::HOME, '/safe')->assertHeader('Content-Security-Policy', "default-src 'self'");
    }

    public function testCountingInTheCache(): void
    {
        $this->app['config']->set('scraper-check.store', 'file');
        $this->app['config']->set('cache.stores.file.path', Testing::folder());
        $check = $this->app->make(ScraperCheck::class);
        self::assertInstanceOf(\ScraperCheck\Laravel\CacheStore::class, $check->settings['store']);
        $this->ask(Testing::CLOUD)->assertStatus(403);
        self::assertSame(['cloud' => 1], array_values($check->watcher->totals(1))[0]);
        $store = $check->settings['store'];
        self::assertSame([1, 2, '2', false, true], [$store->incr('n', 9), $store->incr('n', 9), $store->get('n'), $store->add('n', 'x', 9), $store->add('m', 'x', 9)]);
    }

    public function testCommands(): void
    {
        $this->artisan('scraper-check', ['what' => 'explain', 'about' => Testing::CLOUD])->expectsOutputToContain('yes: Rented server')->assertSuccessful();
        $this->artisan('scraper-check', ['what' => 'report'])->assertSuccessful();
        $this->artisan('scraper-check', ['what' => 'nothing'])->assertExitCode(2);
        self::assertStringContainsString('scraper-check update-lists', implode(array_map(static fn ($event): string => (string) $event->command, $this->app->make(Schedule::class)->events())));
    }

    public function testRoutesAndConfigCanBeCached(): void
    {
        foreach ($this->app['router']->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'are-you-human')) {
                $route->prepareForSerialization();
                $found = true;
            }
        }
        self::assertTrue($found ?? false);
        self::assertIsString(var_export(require __DIR__ . '/../config/scraper-check.php', true));
    }
}

final class AddPolicy
{
    public function handle($request, \Closure $next): mixed
    {
        $response = $next($request);
        $response->headers->set('Content-Security-Policy', "default-src 'self'");

        return $response;
    }
}
