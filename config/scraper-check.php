<?php

declare(strict_types=1);

return [
    // From Cloudflare Turnstile, hCaptcha or reCAPTCHA v2. Without both keys nobody is ever asked.
    'provider' => 'turnstile',
    'site_key' => env('SCRAPER_CHECK_SITE_KEY', ''),
    'secret_key' => env('SCRAPER_CHECK_SECRET_KEY', ''),

    // Where the address lists are kept. "php artisan scraper-check update-lists" downloads them.
    'lists_file' => storage_path('app/scraper-check/addresses.bin'),
    // true = Laravel's scheduler downloads them every week.
    'auto_update' => true,

    // Beginnings of addresses that programs are meant to use. (Only the routes of the "web" group are looked at.)
    'exempt_paths' => ['/api/', '/webhooks/'],

    // The header your own proxy writes the visitor's address in, like "X-Real-IP". Not needed when Laravel's trusted proxies are set.
    'address_header' => '',

    // For who can't do the check: an email address, a phone number, or a page ("/contact").
    'contact' => '',

    // true = count who would be asked, but show the check to nobody.
    'only_watch' => false,

    // Where things are counted. null = in files beside lists_file. Or the name of a store in config/cache.php, like "redis",
    // which several servers can share.
    'store' => null,

    // Every other setting: https://github.com/JDODER260/scraper-check-php#settings
    // One that is a function is written as [App\Support\Visitors::class, 'isStaff'] (a static method), or config:cache can't keep it.
];
