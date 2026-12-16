<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SurveyAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $alertMetadata
     */
    public function __construct(
        public readonly string $alertTitle,
        public readonly string $alertBody,
        public readonly string $priority = 'important',
        public readonly string $categoryLabel = 'Task & Project',
        public readonly ?string $actionUrl = null,
        public readonly array $alertMetadata = [],
    ) {
    }

    public function envelope(): Envelope
    {
        $prefix = $this->priority === 'critical' ? '[CRITICAL] ' : '';

        return new Envelope(
            subject: $prefix . $this->alertTitle . ' — Track My Survey',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.notifications.survey-alert',
        );
    }
}
