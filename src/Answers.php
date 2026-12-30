<?php

declare(strict_types=1);

namespace ScraperCheck\Laravel;

use Illuminate\Http\RedirectResponse;

/**
 * Behind the check's own address. The middleware answers there, so nobody gets here.
 */
final class Answers
{
    public function __invoke(): RedirectResponse
    {
        return redirect('/');
    }
}
