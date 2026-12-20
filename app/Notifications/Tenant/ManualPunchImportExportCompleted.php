<?php

declare(strict_types=1);

namespace App\Notifications\Tenant;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ManualPunchImportExportCompleted extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $type,
        private readonly string $message,
        private readonly ?string $downloadUrl = null,
        private readonly ?string $url = null,
        private readonly string $entityName = 'Manual',
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->entityName.' '.($this->type === 'export' ? 'export' : 'import').' completed',
            'type' => $this->type,
            'message' => $this->message,
            'download_url' => $this->downloadUrl,
            'url' => $this->url,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->line($this->message);
    }
}
