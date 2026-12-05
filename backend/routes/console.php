<?php

// * * * * * cd /var/www/transportpro/backend && php artisan schedule:run >> /dev/null 2>&1
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// Schedule::command('your-command')
//     ->everyMinute()
//     ->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
