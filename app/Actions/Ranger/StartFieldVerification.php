<?php

namespace App\Actions\Ranger;

use App\Exceptions\InvalidStatusTransitionException;
use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\StatusHistory;
use App\Models\User;
use App\Support\NotificationDispatcher;
use Illuminate\Support\Facades\DB;

class StartFieldVerification
{
    public function __construct(
        private readonly NotificationDispatcher $notificationDispatcher,
    ) {}

    public function handle(User $ranger, Incident $incident): Incident
    {
        $this->authorizeRanger($ranger);

        return DB::transaction(function () use ($ranger, $incident): Incident {
            return $this->startVerification($ranger, $incident);
        });
    }

    private function authorizeRanger(User $ranger): void
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403, 'Hanya Ranger aktif yang dapat memulai verifikasi lapangan.');
    }

    private function startVerification(User $ranger, Incident $incident): Incident
    {
        $locked = Incident::with('caseStatus')->whereKey($incident->id)->lockForUpdate()->firstOrFail();

        $this->validateAssignment($locked, $ranger);
        $this->validateStatus($locked);

        $target = $this->resolveTargetStatus();
        $fromStatusId = $locked->case_status_id;

        $this->transitionToInvestigation($locked, $target, $fromStatusId, $ranger);
        $this->notificationDispatcher->fieldVerificationStarted($locked);

        return $this->refreshIncident($locked);
    }

    private function validateAssignment(Incident $locked, User $ranger): void
    {
        abort_unless(
            $locked->assignments()->where('ranger_id', $ranger->id)->exists(),
            403,
            'Kasus ini tidak ditugaskan kepada Ranger yang bersangkutan.'
        );
    }

    private function validateStatus(Incident $locked): void
    {
        if ($locked->caseStatus?->name !== 'Assigned') {
            throw new InvalidStatusTransitionException('Verifikasi lapangan hanya dapat dimulai dari status Assigned.');
        }
    }

    private function resolveTargetStatus(): CaseStatus
    {
        return CaseStatus::where('name', 'Investigation/Response')->firstOrFail();
    }

    private function transitionToInvestigation(Incident $locked, CaseStatus $target, int $fromStatusId, User $ranger): void
    {
        $locked->update(['case_status_id' => $target->id]);

        StatusHistory::create([
            'incident_id' => $locked->id,
            'from_status_id' => $fromStatusId,
            'to_status_id' => $target->id,
            'changed_by' => $ranger->id,
            'note' => 'Verifikasi lapangan dimulai.',
            'changed_at' => now(),
        ]);
    }

    private function refreshIncident(Incident $locked): Incident
    {
        return $locked->fresh(['caseStatus', 'statusHistories.changedBy', 'statusHistories.fromStatus', 'statusHistories.toStatus']);
    }
}
