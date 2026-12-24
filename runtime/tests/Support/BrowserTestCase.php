<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Http\Middleware\FailClosedThrottle;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

abstract class BrowserTestCase extends DatabaseTestCase
{
    protected const ?string SCHEMA_MODULE = 'Identity';
    protected array $browserCookies = [];
    protected ?string $browserIp = null;

    protected function browser(
        string $method, string $path, array $data = [], array $server = [], bool $csrf = true, ?string $rawBody = null,
    ): TestResponse {
        $this->app->make('auth')->forgetGuards();
        $this->app->make('auth')->shouldUse('web');
        $this->app->forgetInstance('auth.driver');
        $this->app->make('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        foreach ($this->app->make('router')->getRoutes() as $route) { $route->flushController(); }
        $this->browserIp ??= '2001:db8:'.implode(':', str_split(bin2hex(random_bytes(10)), 4)).':1';
        $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => 'https://naturally.test', 'REMOTE_ADDR' => $this->browserIp];
        if ($csrf && isset($this->browserCookies['XSRF-TOKEN'])) {
            $headers['HTTP_X_XSRF_TOKEN'] = urldecode($this->browserCookies['XSRF-TOKEN']);
        }
        $url = 'https://'.($server['HTTP_HOST'] ?? 'naturally.test').$path;
        $response = $this->call($method, $url, [], $this->browserCookies, [], array_replace($headers, $server),
            $rawBody ?? json_encode($data, JSON_THROW_ON_ERROR));
        foreach ($response->headers->getCookies() as $cookie) {
            $this->browserCookies[$cookie->getName()] = $cookie->getValue();
        }
        return $response;
    }

    protected function bootstrapBrowser(): void
    {
        $this->browser('GET', '/api/v1/auth/csrf-cookie')->assertNoContent();
    }

    protected function consumeRateLimit(string $name, int $attempts, ?Request $request = null): void
    {
        // Use the real Redis-backed middleware without running every request through the full HTTP kernel.
        $request ??= $this->app->make('request');
        $middleware = $this->app->make(FailClosedThrottle::class);
        for ($attempt = 0; $attempt < $attempts; $attempt++) {
            $middleware->handle($request, static fn () => new Response(), $name);
        }
    }
}
