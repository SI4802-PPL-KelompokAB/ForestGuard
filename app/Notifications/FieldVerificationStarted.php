<?php

namespace App\Notifications;

use App\Models\Incident;
use App\Notifications\Concerns\SendsAppDatabaseIncidentNotification;
use Illuminate\Notifications\Notification;

class FieldVerificationStarted extends Notification
{
    use SendsAppDatabaseIncidentNotification;

    public function __construct(
        private readonly Incident $incident,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toAppDatabase(object $notifiable): array
    {
        return $this->buildIncidentPayload(
            $this->incident,
            'incident.field_verification_started',
            "Verifikasi lapangan laporan {$this->incident->code} telah dimulai.",
            'Investigation/Response',
        );
    }
}
