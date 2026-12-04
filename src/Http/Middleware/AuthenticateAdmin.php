<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Middleware;

use Closure;
use HoangPhamDev\LaravelQuickAdmin\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAdmin
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $admin = $request->user(config('lqa.guard'));

        if (!$admin instanceof Admin) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('lqa.login');
        }

        if ($ability !== null) {
            Gate::forUser($admin)->authorize($ability);
        }

        return $next($request);
    }
}
