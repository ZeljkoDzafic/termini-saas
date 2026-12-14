<?php

declare(strict_types=1);

namespace Tests\Feature\MailRotation;

use App\Mail\AccountDeletionMail;
use App\Mail\AppointmentConfirmedMail;
use App\Mail\PatientOtpCodeMail;
use App\Mail\SignupMail;
use App\Mail\StaffInvitationMail;
use App\Mail\TableReservationMail;
use App\Support\Authorization\Role;
use App\Support\MailRotation\MessagePriority;
use Closure;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Existing mailables carry the class the rotation uses to protect the reserved quota (OTP/verification = critical). */
final class MailPriorityTaggingTest extends TestCase
{
    /** @return array<string, array{Closure(): Mailable, MessagePriority}> */
    public static function mailables(): array
    {
        return [
            'patient otp' => [fn (): Mailable => new PatientOtpCodeMail('123456'), MessagePriority::Critical],
            'signup verification' => [fn (): Mailable => new SignupMail('patient', 'https://example.test/verify/x'), MessagePriority::Critical],
            'staff invitation' => [fn (): Mailable => new StaffInvitationMail('Lokal', Role::Reception, 'https://example.test/invite/x'), MessagePriority::Critical],
            'account deletion confirmation (queued)' => [fn (): Mailable => new AccountDeletionMail(AccountDeletionMail::CONFIRM, 'https://example.test/confirm', null, 'bs'), MessagePriority::Critical],
            'table reservation reminder' => [fn (): Mailable => new TableReservationMail(TableReservationMail::REMINDER, 'Lokal', 'Ulica 1', '20:00', 2, null, 'bs'), MessagePriority::Normal],
            'appointment confirmation' => [fn (): Mailable => new AppointmentConfirmedMail('Lokal', 'Ulica 1', '10:00', null, 'bs'), MessagePriority::Normal],
        ];
    }

    /** @param Closure(): Mailable $make */
    #[DataProvider('mailables')]
    public function test_mailable_is_tagged_with_its_rotation_priority(Closure $make, MessagePriority $expected): void
    {
        Mail::mailer('array')->to('primalac@example.test')->send($make());

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $messages = $transport->messages();
        $this->assertCount(1, $messages);
        $sent = $messages[0];
        $this->assertInstanceOf(SentMessage::class, $sent);
        $email = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame($expected->value, $email->getHeaders()->get(MessagePriority::HEADER)?->getBodyAsString());
    }

    public function test_queued_mailable_serializes_and_retries_until_the_quota_resets(): void
    {
        $mail = new AccountDeletionMail(AccountDeletionMail::CONFIRM, 'https://example.test/confirm', null, 'bs');

        // The queue serializes the mailable: the priority must not be a closure set before dispatch.
        $this->assertNotEmpty(serialize($mail));
        $this->assertGreaterThan(5, $mail->tries);
        $this->assertSame(60, $mail->backoff()[0]);
    }
}
