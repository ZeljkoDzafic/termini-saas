<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class TelegramSetupCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'notifications.channels.telegram.bot_token' => 'test-token-123',
            'notifications.channels.telegram.webhook_secret' => str_repeat('a', 32),
            'notifications.channels.telegram.bot_username' => 'MojZubarBot',
            'notifications.channels.telegram.base_url' => 'https://telegram.test',
            'notifications.channels.telegram.enabled' => true,
        ]);
    }

    public function test_registers_webhook_with_secret_and_reports_state(): void
    {
        Http::fake([
            'telegram.test/bottest-token-123/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'MojZubarBot']]),
            'telegram.test/bottest-token-123/setWebhook' => Http::response(['ok' => true, 'result' => true]),
            'telegram.test/bottest-token-123/getWebhookInfo' => Http::response(['ok' => true, 'result' => ['url' => 'https://mojzubar.test/api/webhooks/telegram', 'pending_update_count' => 0]]),
        ]);

        $this->artisanCommand('notifications:telegram-setup', ['--url' => 'https://mojzubar.test/api/webhooks/telegram'])
            ->expectsOutputToContain('Bot: @MojZubarBot')
            ->expectsOutputToContain('Webhook postavljen')
            ->doesntExpectOutputToContain('test-token-123')
            ->assertSuccessful();

        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/setWebhook')
            && $r['secret_token'] === str_repeat('a', 32)
            && $r['allowed_updates'] === ['message']);
    }

    public function test_refuses_when_username_belongs_to_another_bot(): void
    {
        Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => ['username' => 'DrugiBot']])]);

        $this->artisanCommand('notifications:telegram-setup', ['--url' => 'https://mojzubar.test/x'])->assertFailed();

        Http::assertNotSent(fn (Request $r): bool => str_ends_with($r->url(), '/setWebhook'));
    }

    public function test_refuses_http_url_and_short_secret(): void
    {
        Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => ['username' => 'MojZubarBot']])]);

        $this->artisanCommand('notifications:telegram-setup', ['--url' => 'http://mojzubar.test/x'])->assertFailed();

        config(['notifications.channels.telegram.webhook_secret' => 'kratko']);
        $this->artisanCommand('notifications:telegram-setup', ['--url' => 'https://mojzubar.test/x'])->assertFailed();

        Http::assertNotSent(fn (Request $r): bool => str_ends_with($r->url(), '/setWebhook'));
    }

    public function test_check_mode_does_not_change_webhook(): void
    {
        Http::fake(['telegram.test/*' => Http::response(['ok' => true, 'result' => ['username' => 'MojZubarBot']])]);

        $this->artisanCommand('notifications:telegram-setup', ['--check' => true])->assertSuccessful();

        Http::assertNotSent(fn (Request $r): bool => str_ends_with($r->url(), '/setWebhook'));
    }
}
