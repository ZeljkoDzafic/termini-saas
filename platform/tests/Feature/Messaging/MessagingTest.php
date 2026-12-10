<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Domain\Messaging\BulkMessageService;
use App\Domain\Messaging\ClientMessageSender;
use App\Domain\Messaging\MessageThreadService;
use App\Filament\Practice\Resources\BulkMessages\Pages\ManageBulkMessages;
use App\Filament\Practice\Resources\MessageThreads\MessageThreadResource;
use App\Filament\Practice\Resources\MessageThreads\Pages\ListMessageThreads;
use App\Filament\Practice\Resources\MessageThreads\Pages\ViewMessageThread;
use App\Models\Appointment;
use App\Models\BulkMessage;
use App\Models\ClientSegment;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\MessageThread;
use App\Models\OrganizationPatientRecord;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Crm\Support\RecordingClientMessageSender;
use Tests\Feature\Filament\Support\PracticeSchedulingFixtures;
use Tests\TestCase;

/**
 * Prepiska uz termin (tekst samo na stranici iza linka, kanal nosi obavijest), sabloni poruka i
 * masovne obavijesti segmentu uz pristanak za marketing.
 *
 * @phpstan-import-type Practice from PracticeSchedulingFixtures
 */
final class MessagingTest extends TestCase
{
    use DatabaseTransactions;
    use PracticeSchedulingFixtures;

    private RecordingClientMessageSender $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = new RecordingClientMessageSender;
        $this->app->instance(ClientMessageSender::class, $this->sender);
        Filament::setCurrentPanel(Filament::getPanel('practice'));
        RateLimiter::clear('public');
    }

    public function test_staff_reply_is_encrypted_and_only_a_link_goes_through_the_channel(): void
    {
        [$practice, $thread] = $this->thread();

        $message = app(MessageThreadService::class)->staffReply($thread, 'Dolazite li sa dokumentima?', $practice['user']->id);

        $this->assertTrue($message->notified);
        $this->assertCount(1, $this->sender->sent);
        $this->assertStringContainsString('/poruke/', $this->sender->sent[0]['text']);
        $this->assertStringContainsString('signature=', $this->sender->sent[0]['text']);
        $this->assertStringNotContainsString('dokumentima', $this->sender->sent[0]['text'], 'tekst poruke ne ide kroz kanal');

        $raw = DB::table('messages')->where('id', $message->id)->value('body_enc');
        $stored = is_resource($raw) ? stream_get_contents($raw) : $raw;
        $this->assertStringNotContainsString('dokumentima', is_string($stored) ? $stored : '');
        $this->assertSame('Dolazite li sa dokumentima?', Message::query()->findOrFail($message->id)->body());
    }

    public function test_thread_is_one_per_appointment_and_undelivered_notice_is_flagged(): void
    {
        [$practice, $thread] = $this->thread();
        $appointment = $thread->appointment_id !== null ? Appointment::query()->findOrFail($thread->appointment_id) : null;
        $this->assertNotNull($appointment);
        $this->assertSame($thread->id, app(MessageThreadService::class)->forAppointment($appointment)->id);

        $this->sender->succeed = false;
        $message = app(MessageThreadService::class)->staffReply($thread, 'Poruka', $practice['user']->id);

        $this->assertFalse($message->notified);
        $this->assertSame(1, Message::query()->where('thread_id', $thread->id)->count(), 'poruka je sacuvana i kad obavijest nije dostavljena');
    }

    public function test_client_reads_and_replies_on_the_signed_page_and_closed_thread_rejects(): void
    {
        [$practice, $thread] = $this->thread();
        app(MessageThreadService::class)->staffReply($thread, 'Vidimo se sutra', $practice['user']->id);
        $link = app(MessageThreadService::class)->link($thread);
        $replyUrl = URL::temporarySignedRoute('thread.reply', now()->addDay(), ['organization' => $thread->organization_id, 'thread' => $thread->id]);
        app(TenantContext::class)->forget();

        $this->get($link)->assertOk()->assertSee('Vidimo se sutra');
        $this->post($replyUrl, ['body' => 'Hvala, dolazim'])->assertRedirect();
        $this->post($replyUrl, ['body' => ''])->assertSessionHasErrors('body');

        app(TenantContext::class)->set($practice['organization']->id);
        $incoming = Message::query()->where('thread_id', $thread->id)->where('direction', 'in')->firstOrFail();
        $this->assertSame('Hvala, dolazim', $incoming->body());

        app(MessageThreadService::class)->close($thread);
        app(TenantContext::class)->forget();
        $this->post($replyUrl, ['body' => 'Jos jedna'])->assertRedirect();
        app(TenantContext::class)->set($practice['organization']->id);
        $this->assertSame(1, Message::query()->where('direction', 'in')->count(), 'zatvoren razgovor ne prima poruke');
    }

    public function test_unsigned_or_foreign_thread_links_are_rejected(): void
    {
        [, $mine] = $this->thread();
        [, $theirs] = $this->thread();
        app(TenantContext::class)->forget();

        $this->get(route('thread.show', ['organization' => $mine->organization_id, 'thread' => $mine->id]))->assertForbidden();
        $own = URL::temporarySignedRoute('thread.show', now()->addDay(), ['organization' => $mine->organization_id, 'thread' => $theirs->id]);
        $this->get($own)->assertNotFound();
    }

    public function test_panel_lists_threads_with_unread_marks_read_on_view_and_replies_with_template(): void
    {
        [$practice, $thread] = $this->thread();
        app(MessageThreadService::class)->clientReply($thread, 'Mogu li pomjeriti?');
        MessageTemplate::create(['organization_id' => $practice['organization']->id, 'name' => 'Pozdrav', 'body' => 'Dobrodošli u :practice']);
        $this->actAs($practice);

        $this->assertSame('1', MessageThreadResource::getNavigationBadge());
        Livewire::test(ListMessageThreads::class)->assertCanSeeTableRecords([$thread]);

        Livewire::test(ViewMessageThread::class, ['record' => $thread->getRouteKey()])
            ->callAction('reply', ['body' => 'Naravno, nazovite nas'])
            ->assertNotified();

        $this->assertNull(MessageThreadResource::getNavigationBadge(), 'otvaranje razgovora oznacava poruke procitanim');
        $this->assertSame(1, Message::query()->where('direction', 'out')->count());

        $this->actAs($this->makeBookablePractice(Role::Finance));
        $this->assertFalse(MessageThreadResource::canViewAny());
    }

    public function test_bulk_message_reaches_only_opted_in_segment_members_and_counts_results(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $in = $this->record($practice, 'Pristao', optIn: true, visits: 5);
        $this->record($practice, 'Bez pristanka', optIn: false, visits: 5);
        $this->record($practice, 'Malo posjeta', optIn: true, visits: 0);
        $segment = ClientSegment::create(['organization_id' => $practice['organization']->id, 'name' => 'Redovni', 'rules' => ['min_visits' => 3]]);
        // Pravilo segmenta ne smije iskljuciti opt-in: i segment bez marketing_only salje samo uz pristanak.
        $this->assertCount(1, app(BulkMessageService::class)->audience($segment));

        $bulk = app(BulkMessageService::class)->queue($segment, 'Akcija u :practice ovaj vikend', $practice['user']->id);

        $bulk->refresh();
        $this->assertSame('done', $bulk->status);
        $this->assertSame(1, $bulk->recipients);
        $this->assertSame(1, $bulk->sent);
        $this->assertCount(1, $this->sender->sent);
        $this->assertSame($in->patient_identity_id, $this->sender->sent[0]['patient']);
        $this->assertStringNotContainsString(':practice', $this->sender->sent[0]['text']);
        $this->assertStringContainsString('Akcija u', $this->sender->sent[0]['text']);

        $this->sender->succeed = false;
        $second = app(BulkMessageService::class)->queue($segment, 'Ponovo', $practice['user']->id)->refresh();
        $this->assertSame(1, $second->failed);
    }

    public function test_bulk_panel_creates_a_queued_message_and_is_tenant_isolated(): void
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $this->record($practice, 'Klijent', optIn: true, visits: 1);
        $segment = ClientSegment::create(['organization_id' => $practice['organization']->id, 'name' => 'Svi', 'rules' => []]);

        Livewire::test(ManageBulkMessages::class)
            ->callAction(TestAction::make('create'), ['segment_id' => $segment->id, 'body' => 'Dobrodošli'])
            ->assertNotified();

        $bulk = BulkMessage::query()->firstOrFail();
        $this->assertSame($practice['organization']->id, $bulk->organization_id);

        $other = $this->makeBookablePractice();
        $this->actAs($other);
        Livewire::test(ManageBulkMessages::class)->assertCanNotSeeTableRecords([$bulk]);
        $this->assertSame(0, MessageThread::query()->count());
    }

    /**
     * @return array{0: Practice, 1: MessageThread}
     */
    private function thread(): array
    {
        $practice = $this->makeBookablePractice();
        $this->actAs($practice);
        $patient = $this->makePatient($practice['organization'], 'Klijent Poruka');
        $appointment = $this->bookFor($practice, $patient, $this->tomorrowAt('10:00'));

        return [$practice, app(MessageThreadService::class)->forAppointment($appointment, 'Pitanje o terminu')];
    }

    /**
     * @param  Practice  $practice
     */
    private function record(array $practice, string $name, bool $optIn, int $visits): OrganizationPatientRecord
    {
        $patient = $this->makePatient($practice['organization'], $name);

        $record = OrganizationPatientRecord::create([
            'organization_id' => $practice['organization']->id,
            'patient_identity_id' => $patient->id,
            'status' => 'active',
        ]);
        $record->forceFill(['marketing_opt_in' => $optIn, 'visit_count' => $visits])->save();

        return $record;
    }
}
