<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Authorization\Role;
use App\Support\MailRotation\Concerns\HasMailPriority;
use App\Support\MailRotation\MessagePriority;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class StaffInvitationMail extends Mailable
{
    use HasMailPriority;
    use Queueable, SerializesModels;

    public function __construct(public readonly string $practice, public readonly Role $role, public readonly string $url)
    {
        $this->mailPriority(MessagePriority::Critical);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('signup.invite_mail_subject', ['practice' => $this->practice]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.staff-invitation', with: [
            'practice' => $this->practice,
            'role' => __('signup.roles.'.$this->role->value),
            'url' => $this->url,
        ]);
    }
}
