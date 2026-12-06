<?php

namespace HoangPhamDev\LaravelQuickAdmin\Http\Controllers;

use HoangPhamDev\LaravelQuickAdmin\Services\LoginCaptcha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminSessionController
{
    public function create(LoginCaptcha $captcha): RedirectResponse|Response
    {
        if (Auth::guard(config('lqa.guard'))->check()) {
            return redirect()->route('lqa.dashboard');
        }

        return Inertia::render('auth/login', ['captcha' => $captcha->challenge()]);
    }

    public function store(Request $request, LoginCaptcha $captcha): RedirectResponse
    {
        $token = $request->input('captcha_token');
        // Never flash a one-use token to the session, including when credentials fail validation.
        unset($request['captcha_token']);
        $request->query->remove('captcha_token');

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $remember = (bool) ($credentials['remember'] ?? false);
        unset($credentials['remember']);

        $key = 'lqa.login:'.hash('sha256', Str::lower($credentials['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => __('Too many attempts. Try again in :seconds seconds.', [
                    'seconds' => RateLimiter::availableIn($key),
                ]),
            ]);
        }

        $challenge = $captcha->challenge();
        if ($challenge !== null) {
            if ($challenge['provider'] === 'unavailable') {
                throw ValidationException::withMessages([
                    'captcha_token' => __('CAPTCHA verification is unavailable. Please contact the site administrator.'),
                ]);
            }

            if (!is_string($token) || trim($token) === '') {
                throw ValidationException::withMessages([
                    'captcha_token' => __('Complete CAPTCHA verification and try again.'),
                ]);
            }

            if (!$captcha->verify($token)) {
                RateLimiter::hit($key, 60);

                throw ValidationException::withMessages([
                    'captcha_token' => __('Could not verify CAPTCHA. Please try again.'),
                ]);
            }
        }

        $guard = Auth::guard(config('lqa.guard'));
        if ($remember) {
            $guard->setRememberDuration(max(1, (int) config('lqa.remember_me.duration_minutes', 10080)));
        }

        if (!$guard->attempt($credentials, $remember)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => __('The provided credentials do not match our records.'),
            ]);
        }

        if (!$remember && $request->cookies->has($guard->getRecallerName())) {
            Cookie::expire($guard->getRecallerName());
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        Inertia::flash('lqaToast', [
            'id' => (string) Str::uuid(),
            'message' => __('Signed in successfully.'),
        ]);

        return redirect()->route('lqa.dashboard');
    }

    public function dashboard(): Response
    {
        return Inertia::render('dashboard');
    }

    public function missing(): never
    {
        abort(404);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard(config('lqa.guard'))->logout();
        $request->session()->regenerate(true);

        return redirect()->route('lqa.login');
    }
}
