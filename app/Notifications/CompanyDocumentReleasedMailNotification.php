<?php

namespace App\Notifications;

use App\Models\CompanyDocumentRelease;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

class CompanyDocumentReleasedMailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    private string $releaseUuid;

    private string $title;

    private int $version;

    private string $releasedAt;

    public function __construct(CompanyDocumentRelease $release)
    {
        $this->releaseUuid = $release->uuid;
        $this->title = $release->documentVersion->title;
        $this->version = $release->documentVersion->version;
        $this->releasedAt = $release->released_at->toIso8601String();
        // Persist queue jobs in the release transaction, never send email before commit.
        $this->onConnection('database')->beforeCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Signature requested: '.$this->title)
            ->view('emails.company-document-released', [
                'name' => $notifiable->name,
                'title' => $this->title,
                'version' => $this->version,
                'releasedAt' => $this->releasedAt,
                'signingUrl' => url('/company-documents?release='.$this->releaseUuid),
            ]);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Company document email delivery failed after retries.', [
            'release_uuid' => $this->releaseUuid,
            'exception' => $exception,
        ]);
    }
}
