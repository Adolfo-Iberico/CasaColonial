<?php

namespace Tests\Feature;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    public function test_forwarded_https_is_trusted_only_from_configured_proxy_ips(): void
    {
        $proxyIp = '192.0.2.10';
        $originalEnvironment = $this->setTrustedProxyEnvironment($proxyIp);

        try {
            $this->refreshApplication();

            $this->assertSame([$proxyIp], config('app.trusted_proxies'));

            Route::get('/_test/trusted-proxy-scheme', static function (Request $request) {
                return response()->json(['secure' => $request->isSecure()]);
            });

            $this->call('GET', 'http://localhost/_test/trusted-proxy-scheme', [], [], [], [
                'REMOTE_ADDR' => $proxyIp,
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTPS' => 'off',
            ])->assertOk()->assertExactJson(['secure' => true]);

            $this->call('GET', 'http://localhost/_test/trusted-proxy-scheme', [], [], [], [
                'REMOTE_ADDR' => '198.51.100.20',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTPS' => 'off',
            ])->assertOk()->assertExactJson(['secure' => false]);
        } finally {
            $this->restoreTrustedProxyEnvironment($originalEnvironment);
            TrustProxies::flushState();
        }
    }

    private function setTrustedProxyEnvironment(string $value): array
    {
        $original = [
            'getenv' => getenv('TRUSTED_PROXIES'),
            '_ENV' => $_ENV['TRUSTED_PROXIES'] ?? null,
            '_SERVER' => $_SERVER['TRUSTED_PROXIES'] ?? null,
            'had_env' => array_key_exists('TRUSTED_PROXIES', $_ENV),
            'had_server' => array_key_exists('TRUSTED_PROXIES', $_SERVER),
        ];

        putenv('TRUSTED_PROXIES='.$value);
        $_ENV['TRUSTED_PROXIES'] = $value;
        $_SERVER['TRUSTED_PROXIES'] = $value;

        return $original;
    }

    private function restoreTrustedProxyEnvironment(array $original): void
    {
        if ($original['getenv'] === false) {
            putenv('TRUSTED_PROXIES');
        } else {
            putenv('TRUSTED_PROXIES='.$original['getenv']);
        }

        if ($original['had_env']) {
            $_ENV['TRUSTED_PROXIES'] = $original['_ENV'];
        } else {
            unset($_ENV['TRUSTED_PROXIES']);
        }

        if ($original['had_server']) {
            $_SERVER['TRUSTED_PROXIES'] = $original['_SERVER'];
        } else {
            unset($_SERVER['TRUSTED_PROXIES']);
        }
    }
}
