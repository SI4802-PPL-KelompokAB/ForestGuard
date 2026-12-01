<?php

namespace App\Notifications;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Notifications\Notification;

class FieldVerificationStarted extends Notification
{
    public function __construct(
        private readonly Incident $incident,
        private readonly User $ranger,
    ) {}

    public function via(object $notifiable): array
    {
        return ['appDatabase'];
    }

    public function toAppDatabase(object $notifiable): array
    {
        return [
            'incident_id' => $this->incident->id,
            'code' => $this->incident->code,
            'status' => 'Investigation/Response',
            'ranger_name' => $this->ranger->name,
        ];
    }
}
