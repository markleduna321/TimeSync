<?php

namespace App\Notifications;

use App\Models\CompanyDocumentRelease;
use Illuminate\Notifications\Notification;

class CompanyDocumentReleasedNotification extends Notification
{
    public function __construct(private CompanyDocumentRelease $release) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $version = $this->release->documentVersion;

        return [
            'type' => 'company_document_released',
            'release_uuid' => $this->release->uuid,
            'url' => '/company-documents?release='.$this->release->uuid,
            'message' => $version->title.' (version '.$version->version.') is ready for your review and signature.',
        ];
    }
}
