<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class EmployeeActivationInvitation extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly User $employee,
        public readonly string $token,
        public readonly Carbon $expiresAt
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Activate your EBPAWOS employee account');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.employee-activation-invitation',
            with: [
                'employee' => $this->employee,
                'activationUrl' => route('employee-invitations.show', [
                    'token' => $this->token,
                ]),
                'expiresAt' => $this->expiresAt,
            ]
        );
    }
}
