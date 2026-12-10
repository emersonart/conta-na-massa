<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('catalog:sync --source=remote-json')
    ->weekly()
    ->when(fn () => (bool) config('services.recipe_catalog.sync_enabled') && filled(config('services.recipe_catalog.source_url')));
