<?php

namespace HoangPhamDev\LaravelQuickAdmin\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class LoginCaptcha
{
    private const ACTION = 'admin_login';

    private const ENDPOINTS = [
        'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify',
        'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ];

    /** @return array{provider: 'recaptcha'|'turnstile', siteKey: string, action: string}|array{provider: 'unavailable'}|null */
    public function challenge(): ?array
    {
        if (config('lqa.login_captcha.enabled') !== true) {
            return null;
        }

        $settings = $this->settings();

        return $settings === null ? ['provider' => 'unavailable'] : [
            'provider' => $settings['provider'],
            'siteKey' => $settings['siteKey'],
            'action' => self::ACTION,
        ];
    }

    public function verify(string $token): bool
    {
        $settings = $this->settings();
        if ($settings === null || trim($token) === '') {
            return false;
        }

        $recaptcha = $settings['provider'] === 'recaptcha';
        if (strlen($token) > ($recaptcha ? 4096 : 2048)) {
            return false;
        }

        try {
            $response = Http::asForm()->connectTimeout(3)->timeout(8)
                ->post(self::ENDPOINTS[$settings['provider']], [
                    'secret' => $settings['secret'],
                    'response' => $token,
                ]);
        } catch (ConnectionException) {
            return false;
        }

        $result = $response->json();
        if (!$response->successful() || !is_array($result)
            || ($result['success'] ?? null) !== true || !empty($result['error-codes'])
            || ($result['action'] ?? null) !== self::ACTION
            || !is_string($result['hostname'] ?? null)
            || !in_array(strtolower($result['hostname']), $settings['hostnames'], true)) {
            return false;
        }

        $score = $result['score'] ?? null;

        return !$recaptcha || (is_numeric($score) && $score >= $settings['minScore'] && $score <= 1);
    }

    /** @return array{provider: 'recaptcha'|'turnstile', siteKey: string, secret: string, hostnames: list<string>, minScore: float}|null */
    private function settings(): ?array
    {
        $provider = config('lqa.login_captcha.provider');
        if ($provider !== 'recaptcha' && $provider !== 'turnstile') {
            return null;
        }

        $siteKey = config("lqa.login_captcha.{$provider}.site_key");
        $secret = config("lqa.login_captcha.{$provider}.secret_key");
        $minScore = $provider === 'recaptcha' ? config('lqa.login_captcha.recaptcha.min_score', 0.5) : 0;
        $appUrl = config('app.url');
        $configured = config('lqa.login_captcha.hostnames')
            ?? (is_string($appUrl) ? parse_url($appUrl, PHP_URL_HOST) : null);
        $entries = is_string($configured) ? explode(',', $configured) : (array) $configured;
        $hostnames = [];
        foreach ($entries as $hostname) {
            if (is_string($hostname) && trim($hostname) !== '') {
                $hostnames[] = strtolower(trim($hostname));
            }
        }

        if (!is_string($siteKey) || trim($siteKey) === '' || !is_string($secret) || trim($secret) === ''
            || $hostnames === [] || !is_numeric($minScore) || $minScore < 0 || $minScore > 1) {
            return null;
        }

        return [
            'provider' => $provider,
            'siteKey' => trim($siteKey),
            'secret' => trim($secret),
            'hostnames' => $hostnames,
            'minScore' => (float) $minScore,
        ];
    }
}
