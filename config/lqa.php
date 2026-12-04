<?php

return [
    'prefix' => 'admin',
    'guard' => 'lqa_admin',
    'middleware' => ['web'],
    'name' => 'Laravel Quick Admin',
    'per_page' => 25,
    'locale' => null,
    'timezone' => null,
    'login_captcha' => [
        'enabled' => env('LQA_LOGIN_CAPTCHA_ENABLED', false),
        'provider' => env('LQA_LOGIN_CAPTCHA_PROVIDER'),
        // Comma-separated hostnames. Defaults to the hostname in APP_URL.
        'hostnames' => env('LQA_LOGIN_CAPTCHA_HOSTNAMES'),
        'recaptcha' => [
            'site_key' => env('LQA_RECAPTCHA_SITE_KEY'),
            'secret_key' => env('LQA_RECAPTCHA_SECRET_KEY'),
            'min_score' => env('LQA_RECAPTCHA_MIN_SCORE', 0.5),
        ],
        'turnstile' => [
            'site_key' => env('LQA_TURNSTILE_SITE_KEY'),
            'secret_key' => env('LQA_TURNSTILE_SECRET_KEY'),
        ],
    ],
    'search' => [
        'providers' => [
            \HoangPhamDev\LaravelQuickAdmin\Search\AdminAccountSearchProvider::class,
        ],
    ],
    'paths' => [
        // Root for the admin JS, CSS, Blade and future generated React pages.
        'resources' => 'resources',
    ],
];
