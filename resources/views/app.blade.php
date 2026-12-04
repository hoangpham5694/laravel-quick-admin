<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @viteReactRefresh
    @vite(app(\HoangPhamDev\LaravelQuickAdmin\Support\FrontendPaths::class)->viteEntry())
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
