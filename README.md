# laravel-scraper-check

An **"Are you human?" page for the visitors of your Laravel site who look like scrapers and AI crawlers**, and only for them.

Most people never see it. A visitor who does ticks a box once and isn't asked again for 12 hours. **No address is ever blocked**:
everybody gets the check instead, so a real person behind a VPN can go on.

## Set it up

Laravel 10 or newer, PHP 8.1 or newer.

```
composer require jdoder260/laravel-scraper-check
```

1. Make two free keys for your site at [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/) (or hCaptcha, or reCAPTCHA v2).
   Your site doesn't have to be behind Cloudflare.
2. Put them in `.env`:

```
SCRAPER_CHECK_SITE_KEY=...
SCRAPER_CHECK_SECRET_KEY=...
```

3. Download the address lists. It takes about half a minute. After that Laravel's scheduler does it every week by itself, if you
   [have it running](https://laravel.com/docs/scheduling#running-the-scheduler):

```
php artisan scraper-check update-lists
```

That is all: every route in the `web` group is looked at. Until there are keys and lists, nobody is asked anything. To see who would be asked first, set
`only_watch` to `true`. For that and every other setting:

```
php artisan vendor:publish --tag=scraper-check-config
```

## Who is asked

Programs that say they are scrapers, addresses of known scrapers, rented servers, VPNs and Tor, browsers that don't send what a real one always
sends, whoever asks for hidden files like `/.env`, and anybody who opens more than 60 different pages in a minute.

**Never asked:** people who are signed in, whoever passed, the real crawlers of Google, Bing, Apple and DuckDuckGo,
uptime monitors, your own server, and anything but opening a page. When something breaks (the store, the lists, the provider), the visitor gets through.

## In Laravel

* **Signed in:** whoever `$request->user()` knows is never asked. Other rules: `'signed_in' => [App\Support\Visitors::class, 'isStaff']`, a static method that gets
  the request.
* **A route that is for programs:** `->withoutMiddleware(ScraperCheck\Laravel\Middleware::class)`, or put its beginning in `exempt_paths`. The `api` group is never
  looked at.
* **Behind a proxy:** Laravel's [trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies) are used, if you have set them. Otherwise set
  `address_header`, like `X-Real-IP`.
* **Several servers:** `'store' => 'redis'` counts in that store of `config/cache.php`, for all of them together.
* **Content-Security-Policy:** the check's box is let in on the check page, and only there, whichever middleware writes your policy.
* **Inertia:** who is asked while clicking a link gets the check as a page of its own. Livewire's `wire:navigate` wasn't tried.
* **Addresses without a route** give "not found" before the `web` group, so nobody is asked there.

```
php artisan scraper-check explain 203.0.113.9       would this address be asked, and why?
php artisan scraper-check report                    who was asked, day by day
php artisan scraper-check kept-about 203.0.113.9    what is kept about somebody, --delete takes it away
```

## Settings and the rest

[Every setting](https://github.com/JDODER260/scraper-check-php#settings) is explained at scraper-check, which holds all the rules.

* Your server sends nothing about your visitors to anybody. Only who is asked meets the provider, who then sees their address and browser.
  [Words for your privacy policy](https://jdoder260.github.io/django-scraper-check/legal/).
* **Not in this version**, but in [the one for Django](https://github.com/JDODER260/django-scraper-check): learning from your own visits, and admin pages.
* A scraper that runs a real browser on a home connection and reads slowly gets in. This makes copying a whole site slow and dear, not impossible.

## Use at your own risk

This comes as it is, with no warranty. You are responsible for your own site and for keeping to the laws that apply to it. As far as the law allows, the
authors aren't liable for anything that comes from using it. [The whole notice](https://github.com/JDODER260/laravel-scraper-check/blob/main/DISCLAIMER.md).

[MIT](https://github.com/JDODER260/laravel-scraper-check/blob/main/LICENSE). This project has nothing to do with Cloudflare, hCaptcha, Google or any other company named here.
