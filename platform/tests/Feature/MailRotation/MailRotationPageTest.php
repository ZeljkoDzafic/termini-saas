<?php

namespace Tests\Feature\MailRotation;

use App\Filament\Platform\Pages\MailRotationPage;
use App\Models\User;
use App\Support\MailRotation\CircuitBreaker;
use App\Support\MailRotation\MessagePriority;
use App\Support\MailRotation\StatsRecorder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\SentMessage;
use Tests\TestCase;

/** Optional Filament part of the port (needs the database for users/roles, unlike the core tests). */
class MailRotationPageTest extends TestCase
{
    use DatabaseTransactions; // this repo's TestCase does not wrap tests in a transaction

    private function admin(bool $platformAdmin = true): User
    {
        return User::query()->create([
            'email' => ($platformAdmin ? 'padmin' : 'other').'@example.test',
            'is_platform_admin' => $platformAdmin,
        ])->refresh();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mail_rotation.cache_store' => 'array',
            'mail_rotation.providers' => ['brevo' => [
                'enabled' => true, 'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls', 'username' => 'loginname',
                'password' => 'topsecretpassword', 'from_address' => 'mail@example.test', 'from_name' => 'X',
                'limits' => ['day' => 300], 'weight' => 1, 'priority' => 1,
            ]],
        ]);
        config(['mail_rotation.stats.enabled' => true]);
        Filament::setCurrentPanel(Filament::getPanel('platform'));
    }

    #[Test]
    public function only_platform_admins_can_open_the_page(): void
    {
        $this->actingAs($this->admin(false));
        $this->assertFalse(MailRotationPage::canAccess());

        $this->actingAs($this->admin());
        $this->assertTrue(MailRotationPage::canAccess());
    }

    #[Test]
    public function page_shows_usage_but_never_the_secret(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(MailRotationPage::class)
            ->assertOk()
            ->assertSee('brevo')
            ->assertSee('0 / 300')
            ->assertDontSee('topsecretpassword')
            ->assertDontSee('loginname');
    }

    #[Test]
    public function page_shows_thirty_day_history_and_chart(): void
    {
        app(StatsRecorder::class)->record('brevo', 'sent', MessagePriority::Normal, 5);
        app(StatsRecorder::class)->record('brevo', 'failed_transient', MessagePriority::Normal, 5);
        $this->actingAs($this->admin());

        Livewire::test(MailRotationPage::class)
            ->assertOk()
            ->assertSee('Zadnjih 30 dana')
            ->assertSee('Poslato: 1, greške: 1')
            ->assertSeeHtml('<svg viewBox="0 0 420 90"')
            ->assertSeeHtml('data-day="'.now('UTC')->format('Y-m-d').'"');
    }

    #[Test]
    public function admin_can_switch_a_provider_off_and_on(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(MailRotationPage::class);

        $page->call('toggleProvider', 'brevo');
        $this->assertTrue(app(CircuitBreaker::class)->isManuallyDisabled('brevo'));
        $page->call('toggleProvider', 'brevo');
        $this->assertFalse(app(CircuitBreaker::class)->isManuallyDisabled('brevo'));
    }

    #[Test]
    public function test_message_goes_to_the_admins_own_address_only(): void
    {
        config(['mail.mailers.rotating' => ['transport' => 'array']]);
        Mail::purge('rotating');
        $this->actingAs($this->admin());

        Livewire::test(MailRotationPage::class)->call('sendTest');

        $transport = Mail::mailer('rotating')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $messages = $transport->messages();
        $this->assertCount(1, $messages);
        $first = $messages->first();
        $this->assertInstanceOf(SentMessage::class, $first);
        $to = $first->getEnvelope()->getRecipients();
        $this->assertCount(1, $to);
        $this->assertSame('padmin@example.test', $to[0]->getAddress());
    }
}
