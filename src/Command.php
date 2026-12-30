<?php

declare(strict_types=1);

namespace ScraperCheck\Laravel;

use Illuminate\Console\Command as Base;
use ScraperCheck\Cli;
use ScraperCheck\ScraperCheck;

final class Command extends Base
{
    protected $signature = 'scraper-check
        {what : update-lists, explain, report or kept-about}
        {about? : an address, or for report: how many days}
        {--name= : for explain: the browser\'s name (User-Agent) it used}
        {--delete : for kept-about: delete it all}';
    protected $description = 'The scraper check: its address lists, who was asked, and what is kept about an address';

    public function handle(ScraperCheck $check): int
    {
        return Cli::run($check, (string) $this->argument('what'), (string) $this->argument('about'), (string) $this->option('name'), (bool) $this->option('delete'), $this->line(...));
    }
}
