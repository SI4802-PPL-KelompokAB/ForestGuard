<?php

namespace App\Support;

use App\Models\Incident;
use App\Models\Patrol;
use App\Models\Role;
use App\Models\User;
use App\Notifications\FieldInvestigationUpdated;
use App\Notifications\FieldVerificationStarted;
use App\Notifications\WorkflowNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Notification;

class NotificationDispatcher
{
    public function incidentReported(Incident $incident): void
    {
        $this->notifyAdmins(new WorkflowNotification([
            'event' => 'incident.reported',
            'message' => "Laporan {$incident->code} baru dikirim dan menunggu verifikasi.",
            'incident_id' => $incident->id,
            'code' => $incident->code,
        ]));
    }

    public function incidentVerificationDecided(Incident $incident, string $status): void
    {
        $citizen = $this->citizenReporter($incident);
        if (! $citizen) {
            return;
        }

        $message = $status === 'Rejected'
            ? "Laporan {$incident->code} ditolak: {$incident->reject_reason}"
            : "Laporan {$incident->code} telah diverifikasi.";

        $citizen->notifyNow(new WorkflowNotification([
            'event' => 'incident.verification_decided',
            'message' => $message,
            'incident_id' => $incident->id,
            'code' => $incident->code,
            'status' => $status,
        ]));
    }

    public function incidentAssigned(Incident $incident): void
    {
        $notification = new WorkflowNotification([
            'event' => 'incident.ranger_assigned',
            'message' => "Kasus {$incident->code} baru ditugaskan kepada Anda.",
            'incident_id' => $incident->id,
            'code' => $incident->code,
        ]);

        foreach ($this->assignedRangers($incident) as $ranger) {
            $ranger->notifyNow($notification);
        }

        $citizen = $this->citizenReporter($incident);
        if ($citizen) {
            $citizen->notifyNow(new WorkflowNotification([
                'event' => 'incident.ranger_assigned',
                'message' => "Laporan {$incident->code} telah ditugaskan kepada Ranger.",
                'incident_id' => $incident->id,
                'code' => $incident->code,
            ]));
        }
    }

    public function patrolAssigned(Patrol $patrol): void
    {
        $ranger = $patrol->ranger;
        if (! $ranger?->isUsable() || ! $ranger->isRanger()) {
            return;
        }

        $ranger->notifyNow(new WorkflowNotification([
            'event' => 'patrol.assigned',
            'message' => "Patroli {$patrol->code} baru ditugaskan kepada Anda.",
            'patrol_id' => $patrol->id,
            'code' => $patrol->code,
        ]));
    }

    public function fieldVerificationStarted(Incident $incident): void
    {
        $notification = new FieldVerificationStarted($incident);
        $this->notifyAdmins($notification);

        $citizen = $this->citizenReporter($incident);
        $citizen?->notifyNow($notification);
    }

    public function investigationUpdated(Incident $incident, string $status): void
    {
        $notification = new FieldInvestigationUpdated($incident, $status);
        $this->notifyAdmins($notification);
    }

    public function incidentResolved(Incident $incident): void
    {
        $notification = new WorkflowNotification([
            'event' => 'incident.resolved',
            'message' => "Kasus {$incident->code} telah diselesaikan.",
            'incident_id' => $incident->id,
            'code' => $incident->code,
            'status' => 'Resolved',
        ]);

        foreach ($this->assignedRangers($incident) as $ranger) {
            $ranger->notifyNow($notification);
        }

        $citizen = $this->citizenReporter($incident);
        $citizen?->notifyNow($notification);
    }

    private function notifyAdmins(Notification $notification): void
    {
        User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))
            ->each(fn (User $admin) => $admin->notifyNow($notification));
    }

    private function citizenReporter(Incident $incident): ?User
    {
        $reporter = $incident->reporter;

        return $reporter?->isUsable() && $reporter->isCitizen() ? $reporter : null;
    }

    /**
     * @return Collection<int, User>
     */
    private function assignedRangers(Incident $incident): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($query) => $query->where('name', Role::RANGER))
            ->whereIn('id', $incident->assignments()->pluck('ranger_id'))
            ->get();
    }
}
