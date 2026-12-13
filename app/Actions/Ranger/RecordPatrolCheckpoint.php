<?php

namespace App\Actions\Ranger;

use App\Enums\PatrolStatus;
use App\Exceptions\PatrolConflict;
use App\Models\PatrolCheckpoint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecordPatrolCheckpoint
{
    public function __construct(private RecordPatrolTrack $recordPatrolTrack) {}

    /** @param array{latitude: float|string, longitude: float|string} $coordinates */
    public function handle(User $ranger, int $patrolId, int $plannedCheckpointId, array $coordinates): PatrolCheckpoint
    {
        $this->authorizeRanger($ranger);

        return DB::transaction(function () use ($ranger, $patrolId, $plannedCheckpointId, $coordinates): PatrolCheckpoint {
            return $this->recordCheckpoint($ranger, $patrolId, $plannedCheckpointId, $coordinates);
        }, 3);
    }

    private function authorizeRanger(User $ranger): void
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403);
    }

    /**
     * @param  array{latitude: float|string, longitude: float|string}  $coordinates
     */
    private function recordCheckpoint(User $ranger, int $patrolId, int $plannedCheckpointId, array $coordinates): PatrolCheckpoint
    {
        $lockedRanger = $this->lockRanger($ranger);
        $patrol = $this->lockPatrol($lockedRanger, $patrolId);
        $this->validatePatrolStatus($patrol);

        $planned = $this->lockPlannedCheckpoint($patrol, $plannedCheckpointId);

        if ($planned->visited_at !== null) {
            return $planned;
        }

        $this->markCheckpointVisited($planned, $coordinates);
        $this->recordTrackPoint($lockedRanger, $patrol, $planned);

        return $planned;
    }

    private function lockRanger(User $ranger): User
    {
        $lockedRanger = User::withTrashed()->whereKey($ranger->id)->lockForUpdate()->firstOrFail();
        abort_unless($lockedRanger->isRanger() && $lockedRanger->isUsable(), 403);

        return $lockedRanger;
    }

    private function lockPatrol(User $lockedRanger, int $patrolId)
    {
        return $lockedRanger->patrols()->whereKey($patrolId)->lockForUpdate()->firstOrFail();
    }

    private function validatePatrolStatus($patrol): void
    {
        if ($patrol->status !== PatrolStatus::InProgress) {
            throw new PatrolConflict('Checkpoint hanya dapat dicatat saat patroli Berlangsung.');
        }
    }

    private function lockPlannedCheckpoint($patrol, int $plannedCheckpointId): PatrolCheckpoint
    {
        return $patrol->patrolCheckpoints()->whereKey($plannedCheckpointId)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array{latitude: float|string, longitude: float|string}  $coordinates
     */
    private function markCheckpointVisited(PatrolCheckpoint $planned, array $coordinates): void
    {
        $planned->update([
            'visited_at' => now('UTC'),
            'latitude' => $coordinates['latitude'],
            'longitude' => $coordinates['longitude'],
        ]);
    }

    private function recordTrackPoint(User $lockedRanger, $patrol, PatrolCheckpoint $planned): void
    {
        $this->recordPatrolTrack->handle($lockedRanger, $patrol->id, [[
            'client_uuid' => (string) Str::uuid(),
            'latitude' => $planned->latitude,
            'longitude' => $planned->longitude,
            'recorded_at' => $planned->visited_at->toISOString(),
        ]]);
    }
}
