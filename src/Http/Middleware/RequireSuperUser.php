<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireSuperUser
{
    public function __construct(private readonly AuthenticateAdmin $authenticate)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        return $this->authenticate->handle($request, static function (Request $request) use ($next): Response {
            abort_unless($request->user(config('lqa.guard'))->is_super_user, 403);

            return $next($request);
        });
    }
}
