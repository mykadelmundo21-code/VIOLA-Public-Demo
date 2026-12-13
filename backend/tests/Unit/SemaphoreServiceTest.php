<?php

namespace Tests\Unit;

use App\Services\SemaphoreService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class SemaphoreServiceTest extends TestCase
{
    public function test_it_skips_sending_and_returns_mock_when_disabled(): void
    {
        Http::fake();
        Log::shouldReceive('info')
            ->once()
            ->withArgs(function ($message) {
                return str_contains($message, 'Semaphore SMS disabled')
                    && !str_contains($message, '639171234567')
                    && !str_contains($message, 'Test message');
            });

        Config::set('services.semaphore.enabled', false);
        Config::set('services.semaphore.api_key', null);

        $service = new SemaphoreService();
        $this->assertFalse($service->isEnabled());

        $result = $service->send('09171234567', 'Test message');

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertEquals('mock-dry-run', $result[0]['message_id']);
        $this->assertEquals('639171234567', $result[0]['recipient']);
        $this->assertEquals('mock_sent', $result[0]['status']);
        $this->assertTrue($result[0]['is_dry_run']);

        Http::assertNothingSent();
    }

    public function test_it_validates_number_even_when_disabled(): void
    {
        Config::set('services.semaphore.enabled', false);

        $service = new SemaphoreService();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid Philippine mobile number.');

        $service->send('12345', 'Test message');
    }

    public function test_it_throws_exception_if_api_key_missing_when_enabled(): void
    {
        Config::set('services.semaphore.enabled', true);
        Config::set('services.semaphore.api_key', null);

        $service = new SemaphoreService();
        $this->assertTrue($service->isEnabled());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Semaphore API key is not configured.');

        $service->send('09171234567', 'Test message');
    }

    public function test_it_makes_http_call_when_enabled(): void
    {
        Config::set('services.semaphore.enabled', true);
        Config::set('services.semaphore.api_key', 'test-api-key');
        Config::set('services.semaphore.sender_name', 'VIOLA');

        Http::fake([
            'https://api.semaphore.co/api/v4/messages' => Http::response([
                [
                    'message_id' => 9999,
                    'recipient' => '639171234567',
                    'message' => 'Test message',
                    'status' => 'Queued',
                ],
            ], 200),
        ]);

        $service = new SemaphoreService();
        $result = $service->send('09171234567', 'Test message');

        $this->assertIsArray($result);
        $this->assertEquals(9999, $result[0]['message_id']);
        $this->assertEquals('Queued', $result[0]['status']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.semaphore.co/api/v4/messages'
                && $request['apikey'] === 'test-api-key'
                && $request['number'] === '639171234567'
                && $request['message'] === 'Test message'
                && $request['sendername'] === 'VIOLA';
        });
    }
}
