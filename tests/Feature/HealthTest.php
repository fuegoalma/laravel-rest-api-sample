<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function testHealthCheckSucceedsWithoutAuthentication(): void
    {
        $this->withoutToken()->getJson('/health')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'status' => 'ok',
                    'checks' => ['database' => 'ok'],
                ],
            ]);
    }

    public function testHealthCheckIsNotRateLimited(): void
    {
        $this->withoutToken();

        // well above the login rate limit, to confirm /health has no throttling of its own
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/health')->assertStatus(200);
        }
    }
}
