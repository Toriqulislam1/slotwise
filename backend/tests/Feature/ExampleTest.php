<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_returns_api_status_json(): void
    {
        $response = $this->getJson('/');

        $response->assertOk()
            ->assertExactJson([
                'name' => config('app.name'),
                'status' => 'ok',
                'api' => url('/api/v1'),
            ]);
    }

    public function test_reverse_proxy_https_header_is_trusted(): void
    {
        $response = $this->withServerVariables([
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'REMOTE_ADDR' => '172.67.160.30',
        ])->getJson('/');

        $this->assertTrue(request()->isSecure());
        $response->assertOk()
            ->assertJsonPath('status', 'ok');
        $this->assertStringStartsWith('https://', (string) $response->json('api'));
    }

    public function test_health_endpoint_returns_ok(): void
    {
        $this->get('/up')->assertOk();
    }
}
