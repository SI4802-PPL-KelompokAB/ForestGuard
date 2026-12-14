<?php

namespace App\Notifications\Concerns;

use App\Models\Incident;

trait SendsAppDatabaseIncidentNotification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['appDatabase'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildIncidentPayload(Incident $incident, string $event, string $message, string $status): array
    {
        return [
            'event' => $event,
            'message' => $message,
            'incident_id' => $incident->id,
            'code' => $incident->code,
            'status' => $status,
        ];
    }
}
