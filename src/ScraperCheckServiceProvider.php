<?php

declare(strict_types=1);

namespace ScraperCheck\Laravel;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use ScraperCheck\Csp;
use ScraperCheck\ScraperCheck;

final class ScraperCheckServiceProvider extends ServiceProvider
{
    /** No slash at the end: Laravel's .htaccess takes it away, and a form doesn't survive that. */
    private const HUMAN_PATH = '/are-you-human';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/scraper-check.php', 'scraper-check');
        $this->app->singleton(ScraperCheck::class, static function (Application $app): ScraperCheck {
            $settings = $app['config']['scraper-check'];
            unset($settings['auto_update']);
            if (is_string($settings['store'] ?? null)) {
                $settings['store'] = new CacheStore(Cache::store($settings['store']));
            }

            return new ScraperCheck($settings + [
                'human_path' => self::HUMAN_PATH,
                'signed_in' => static fn (Request $request): bool => $request->user() !== null,
                'log' => static fn (string $level, string $text) => Log::log($level, $text),
            ]);
        });
    }

    public function boot(Router $router): void
    {
        // Last in the group: by then the session is there, and who is signed in is known.
        $this->callAfterResolving(HttpKernel::class, static function (HttpKernel $kernel): void {
            $kernel->appendMiddlewareToGroup('web', Middleware::class);
        });
        if (!$this->app->routesAreCached()) {
            $path = trim($this->app['config']['scraper-check.human_path'] ?? self::HUMAN_PATH, '/');
            foreach ([$path, "$path/style.css"] as $one) {
                $router->any($one, Answers::class)->middleware(Middleware::class);
            }
        }
        // A Content-Security-Policy is mostly added on the way out, after the middleware.
        $this->app['events']->listen(RequestHandled::class, static function (RequestHandled $event): void {
            if ($event->request->attributes->get(Middleware::ASKING)) {
                foreach ($event->response->headers->all() as $name => $values) {
                    if (Csp::isPolicy($name)) {
                        $event->response->headers->set($name, array_map(app(ScraperCheck::class)->csp(...), $values));
                    }
                }
            }
        });
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/scraper-check.php' => config_path('scraper-check.php')], 'scraper-check-config');
            $this->commands([Command::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                if ($this->app['config']['scraper-check.auto_update'] ?? false) {
                    $schedule->command('scraper-check update-lists')->weeklyOn(0, '4:17')->withoutOverlapping()->onOneServer();
                }
            });
        }
    }
}
