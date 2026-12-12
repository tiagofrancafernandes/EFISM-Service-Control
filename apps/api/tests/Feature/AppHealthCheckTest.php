<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class AppHealthCheckTest extends TestCase
{
    public function testWebHealthCheckRoutesReturnOkForGetAndPost(): void
    {
        foreach (['/', '/up', '/health'] as $uri) {
            $getResponse = $this->getJson($uri);
            $getResponse->assertOk()
                ->assertJson([
                    'status' => 'ok',
                    'method' => 'GET',
                ])
                ->assertJsonStructure(['status', 'app', 'environment', 'method', 'timestamp']);

            $postResponse = $this->withoutMiddleware()->postJson($uri);
            $postResponse->assertOk()
                ->assertJson([
                    'status' => 'ok',
                    'method' => 'POST',
                ])
                ->assertJsonStructure(['status', 'app', 'environment', 'method', 'timestamp']);
        }
    }

    public function testApiHealthCheckRoutesReturnOkForGetAndPost(): void
    {
        foreach (['/api', '/api/up', '/api/health'] as $uri) {
            $getResponse = $this->getJson($uri);
            $getResponse->assertOk()
                ->assertJson([
                    'status' => 'ok',
                    'method' => 'GET',
                ])
                ->assertJsonStructure(['status', 'app', 'environment', 'method', 'timestamp']);

            $postResponse = $this->postJson($uri);
            $postResponse->assertOk()
                ->assertJson([
                    'status' => 'ok',
                    'method' => 'POST',
                ])
                ->assertJsonStructure(['status', 'app', 'environment', 'method', 'timestamp']);
        }
    }

    public function testHealthCheckRoutesRejectUnsupportedMethods(): void
    {
        foreach (['/api', '/api/up', '/api/health', '/api/ping'] as $uri) {
            $this->deleteJson($uri)->assertMethodNotAllowed();
            $this->putJson($uri)->assertMethodNotAllowed();
        }
    }

    public function testPingRoutesReturnPongForGetAndPost(): void
    {
        $this->getJson('/ping')
            ->assertOk()
            ->assertJson(['pong' => true, 'method' => 'GET'])
            ->assertJsonStructure(['pong', 'method', 'timestamp']);

        $this->withoutMiddleware()->postJson('/ping')
            ->assertOk()
            ->assertJson(['pong' => true, 'method' => 'POST'])
            ->assertJsonStructure(['pong', 'method', 'timestamp']);

        $this->getJson('/api/ping')
            ->assertOk()
            ->assertJson(['pong' => true, 'method' => 'GET'])
            ->assertJsonStructure(['pong', 'method', 'timestamp']);

        $this->postJson('/api/ping')
            ->assertOk()
            ->assertJson(['pong' => true, 'method' => 'POST'])
            ->assertJsonStructure(['pong', 'method', 'timestamp']);
    }
}
