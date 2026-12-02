<?php

namespace App\Actions\Incidents;

use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\Role;
use App\Models\User;
use App\Support\NotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignIncidentRangers
{
    public function __construct(
        private readonly TransitionIncidentStatus $transitionIncidentStatus,
        private readonly NotificationDispatcher $notificationDispatcher,
    ) {}

    /**
     * Assign one or more active Rangers to a Verified incident and transition status to Assigned.
     *
     * @param  array<int, int|string>  $rangerIds
     *
     * @throws InvalidStatusTransitionException|ValidationException
     */
    public function handle(User $actor, Incident $incident, array $rangerIds, ?string $note = null): Incident
    {
        abort_unless($actor->isAdmin() && $actor->isUsable(), 403, 'Hanya Administrator aktif yang dapat menugaskan Ranger.');

        $normalizedIds = array_values(array_unique(array_map('intval', $rangerIds)));
        if ($normalizedIds === []) {
            throw ValidationException::withMessages([
                'ranger_ids' => ['Minimal satu Ranger harus dipilih.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $incident, $normalizedIds, $note): Incident {
            $lockedIncident = Incident::with(['caseStatus'])->whereKey($incident->id)->lockForUpdate()->firstOrFail();

            if ($lockedIncident->caseStatus?->name !== 'Verified') {
                throw new InvalidStatusTransitionException('Penugasan Ranger hanya dapat dilakukan pada kasus berstatus Verified.');
            }

            $validRangerIds = User::query()
                ->whereIn('id', $normalizedIds)
                ->where('is_active', true)
                ->whereHas('role', fn ($query) => $query->where('name', Role::RANGER))
                ->pluck('id')
                ->all();

            if (count($validRangerIds) !== count($normalizedIds)) {
                throw ValidationException::withMessages([
                    'ranger_ids' => ['Terdapat petugas yang dipilih tidak valid atau sudah tidak aktif.'],
                ]);
            }

            $assignedAt = now();
            foreach ($validRangerIds as $rangerId) {
                IncidentAssignment::firstOrCreate(
                    [
                        'incident_id' => $lockedIncident->id,
                        'ranger_id' => $rangerId,
                    ],
                    [
                        'assigned_by' => $actor->id,
                        'assigned_at' => $assignedAt,
                    ]
                );
            }

            $this->transitionIncidentStatus->handle($actor, $lockedIncident, 'Assigned', [
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);
            $this->notificationDispatcher->incidentAssigned($lockedIncident);

            return $lockedIncident->fresh([
                'caseStatus',
                'assignments.ranger',
                'assignments.assignedBy',
                'statusHistories',
            ]);
        });
    }
}
