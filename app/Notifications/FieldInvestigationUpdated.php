<?php

namespace App\Notifications;

use App\Models\Incident;
use Illuminate\Notifications\Notification;

class FieldInvestigationUpdated extends Notification
{
    public function __construct(
        private readonly Incident $incident,
        private readonly string $statusName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['appDatabase'];
    }

    public function toAppDatabase(object $notifiable): array
    {
        return [
            'event' => 'incident.investigation_updated',
            'message' => "Pembaruan investigasi kasus {$this->incident->code} diterima. Status: {$this->statusName}.",
            'incident_id' => $this->incident->id,
            'code' => $this->incident->code,
            'status' => $this->statusName,
        ];
    }
}
