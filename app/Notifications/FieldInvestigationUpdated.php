<?php

namespace App\Notifications;

use App\Models\Incident;
use App\Notifications\Concerns\SendsAppDatabaseIncidentNotification;
use Illuminate\Notifications\Notification;

class FieldInvestigationUpdated extends Notification
{
    use SendsAppDatabaseIncidentNotification;

    public function __construct(
        private readonly Incident $incident,
        private readonly string $statusName,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toAppDatabase(object $notifiable): array
    {
        return $this->buildIncidentPayload(
            $this->incident,
            'incident.investigation_updated',
            "Pembaruan investigasi kasus {$this->incident->code} diterima. Status: {$this->statusName}.",
            $this->statusName,
        );
    }
}
