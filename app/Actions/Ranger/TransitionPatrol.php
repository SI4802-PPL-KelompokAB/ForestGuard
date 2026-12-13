<?php

namespace App\Actions\Ranger;

use App\Enums\PatrolStatus;
use App\Exceptions\PatrolConflict;
use App\Models\Patrol;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransitionPatrol
{
    public function handle(User $ranger, int $patrolId, PatrolStatus $target): Patrol
    {
        $this->authorizeRanger($ranger);
        $this->validateTargetStatus($target);

        return DB::transaction(function () use ($ranger, $patrolId, $target): Patrol {
            return $this->executeTransition($ranger, $patrolId, $target);
        }, 3);
    }

    private function authorizeRanger(User $ranger): void
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403);
    }

    private function validateTargetStatus(PatrolStatus $target): void
    {
        abort_unless(in_array($target, [PatrolStatus::InProgress, PatrolStatus::Completed], true), 409);
    }

    private function executeTransition(User $ranger, int $patrolId, PatrolStatus $target): Patrol
    {
        $lockedRanger = $this->lockRanger($ranger);
        $patrol = $this->lockPatrol($lockedRanger, $patrolId);

        $this->validateCurrentStatus($patrol, $target);

        if ($target === PatrolStatus::InProgress) {
            $this->handleStartPatrol($lockedRanger, $patrol);
        } else {
            $this->handleCompletePatrol($patrol);
        }

        $patrol->status = $target;
        $patrol->save();

        return $patrol;
    }

    private function lockRanger(User $ranger): User
    {
        $lockedRanger = User::withTrashed()->whereKey($ranger->id)->lockForUpdate()->firstOrFail();
        abort_unless($lockedRanger->isRanger() && $lockedRanger->isUsable(), 403);

        return $lockedRanger;
    }

    private function lockPatrol(User $lockedRanger, int $patrolId): Patrol
    {
        return $lockedRanger->patrols()->whereKey($patrolId)->lockForUpdate()->firstOrFail();
    }

    private function validateCurrentStatus(Patrol $patrol, PatrolStatus $target): void
    {
        $expected = $target === PatrolStatus::InProgress ? PatrolStatus::Assigned : PatrolStatus::InProgress;

        if ($patrol->status !== $expected) {
            throw new PatrolConflict('Status patroli sudah berubah. Muat ulang untuk melihat kondisi terbaru.');
        }
    }

    private function handleStartPatrol(User $lockedRanger, Patrol $patrol): void
    {
        $active = $lockedRanger->patrols()->where('status', PatrolStatus::InProgress)->lockForUpdate()->first();

        if ($active) {
            throw new PatrolConflict('Selesaikan patroli yang sedang berlangsung sebelum memulai tugas lain.');
        }

        $patrol->started_at = now('UTC');
        $patrol->ended_at = null;
    }

    private function handleCompletePatrol(Patrol $patrol): void
    {
        $patrol->ended_at = now('UTC');
    }
}
