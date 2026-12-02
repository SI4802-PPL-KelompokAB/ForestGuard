<?php

namespace App\Notifications;

use App\Models\Incident;
use Illuminate\Notifications\Notification;

class FieldVerificationStarted extends Notification
{
    public function __construct(
        private readonly Incident $incident,
    ) {}

    public function via(object $notifiable): array
    {
        return ['appDatabase'];
    }

    public function toAppDatabase(object $notifiable): array
    {
        return [
            'event' => 'incident.field_verification_started',
            'message' => "Verifikasi lapangan laporan {$this->incident->code} telah dimulai.",
            'incident_id' => $this->incident->id,
            'code' => $this->incident->code,
            'status' => 'Investigation/Response',
        ];
    }
}
