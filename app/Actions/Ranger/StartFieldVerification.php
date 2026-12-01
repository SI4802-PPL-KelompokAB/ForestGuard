<?php

namespace App\Actions\Ranger;

use App\Exceptions\InvalidStatusTransitionException;
use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\StatusHistory;
use App\Models\User;
use App\Notifications\FieldVerificationStarted;
use Illuminate\Support\Facades\DB;

class StartFieldVerification
{
    public function handle(User $ranger, Incident $incident): Incident
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403, 'Hanya Ranger aktif yang dapat memulai verifikasi lapangan.');

        $incident = DB::transaction(function () use ($ranger, $incident): Incident {
            $locked = Incident::with('caseStatus')->whereKey($incident->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $locked->assignments()->where('ranger_id', $ranger->id)->exists(),
                403,
                'Kasus ini tidak ditugaskan kepada Ranger yang bersangkutan.'
            );

            if ($locked->caseStatus?->name !== 'Assigned') {
                throw new InvalidStatusTransitionException('Verifikasi lapangan hanya dapat dimulai dari status Assigned.');
            }

            $target = CaseStatus::where('name', 'Investigation/Response')->firstOrFail();
            $fromStatusId = $locked->case_status_id;

            $locked->update(['case_status_id' => $target->id]);
            StatusHistory::create([
                'incident_id' => $locked->id,
                'from_status_id' => $fromStatusId,
                'to_status_id' => $target->id,
                'changed_by' => $ranger->id,
                'note' => 'Verifikasi lapangan dimulai.',
                'changed_at' => now(),
            ]);

            $admins = User::query()
                ->whereHas('role', fn ($query) => $query->where('name', 'admin'))
                ->where('is_active', true)
                ->get();

            DB::afterCommit(function () use ($admins, $ranger, $locked): void {
                foreach ($admins as $admin) {
                    $admin->notifyNow(new FieldVerificationStarted($locked, $ranger));
                }

                $locked->reporter?->notifyNow(new FieldVerificationStarted($locked, $ranger));
            });

            return $locked->fresh(['caseStatus', 'statusHistories.changedBy', 'statusHistories.fromStatus', 'statusHistories.toStatus']);
        });

        return $incident;
    }
}
