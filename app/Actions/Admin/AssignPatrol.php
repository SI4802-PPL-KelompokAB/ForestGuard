<?php

namespace App\Actions\Admin;

use App\Enums\PatrolStatus;
use App\Events\PatrolAssigned;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Patrol;
use App\Models\User;
use App\Support\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AssignPatrol
{
    public function __construct(
        private readonly NotificationDispatcher $notificationDispatcher,
    ) {}

    /**
     * @param  array{ranger_id: int|string, forest_area_id: int|string, scheduled_at: string, checkpoint_ids: array<int, int|string>}  $data
     */
    public function handle(User $admin, array $data): Patrol
    {
        $this->authorizeAdmin($admin);

        return DB::transaction(function () use ($admin, $data): Patrol {
            $ranger = $this->fetchAndValidateRanger($data['ranger_id']);
            $area = $this->fetchAndValidateForestArea($data['forest_area_id']);
            $checkpoints = $this->fetchAndValidateCheckpoints($data['checkpoint_ids'], $area);

            $patrol = $this->createPatrol($ranger, $area, $admin, $data['scheduled_at']);
            $this->assignCheckpointsToPatrol($patrol, $checkpoints);
            $this->dispatchNotificationsAndEvents($patrol);

            return $patrol;
        }, 3);
    }

    private function authorizeAdmin(User $admin): void
    {
        abort_unless($admin->isAdmin() && $admin->isUsable(), 403);
    }

    private function fetchAndValidateRanger(int|string $rangerId): User
    {
        $ranger = User::query()->whereKey($rangerId)->lockForUpdate()->first();

        if (!$ranger || !$ranger->isUsable() || !$ranger->isRanger()) {
            throw ValidationException::withMessages(['ranger_id' => 'Pilih Ranger aktif yang tersedia.']);
        }

        return $ranger;
    }

    private function fetchAndValidateForestArea(int|string $areaId): ForestArea
    {
        $area = ForestArea::query()->whereKey($areaId)->lockForUpdate()->first();

        if (!$area) {
            throw ValidationException::withMessages(['forest_area_id' => 'Pilih area hutan yang tersedia.']);
        }

        return $area;
    }

    private function fetchAndValidateCheckpoints(array $checkpointIds, ForestArea $area)
    {
        $checkpoints = Checkpoint::query()->whereIn('id', $checkpointIds)
            ->where('forest_area_id', $area->id)->orderBy('id')->lockForUpdate()->get();

        if ($checkpoints->isEmpty() || $checkpoints->count() !== count($checkpointIds)) {
            throw ValidationException::withMessages(['checkpoint_ids' => 'Checkpoint yang dipilih tidak sesuai area hutan atau sudah tidak tersedia.']);
        }

        return $checkpoints;
    }

    private function createPatrol(User $ranger, ForestArea $area, User $admin, string $scheduledAt): Patrol
    {
        return Patrol::query()->create([
            'code' => 'P-'.Str::ulid(),
            'client_uuid' => (string) Str::uuid(),
            'ranger_id' => $ranger->id,
            'forest_area_id' => $area->id,
            'created_by' => $admin->id,
            'scheduled_at' => CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $scheduledAt, config('app.timezone'))->utc(),
            'created_at' => CarbonImmutable::now('UTC'),
            'status' => PatrolStatus::Assigned,
        ]);
    }

    private function assignCheckpointsToPatrol(Patrol $patrol, $checkpoints): void
    {
        foreach ($checkpoints->sortBy([['code', 'asc'], ['id', 'asc']])->values() as $index => $checkpoint) {
            $patrol->patrolCheckpoints()->create([
                'client_uuid' => (string) Str::uuid(),
                'checkpoint_id' => $checkpoint->id,
                'sequence' => $index + 1,
            ]);
        }
    }

    private function dispatchNotificationsAndEvents(Patrol $patrol): void
    {
        $this->notificationDispatcher->patrolAssigned($patrol);

        DB::afterCommit(function () use ($patrol): void {
            try {
                PatrolAssigned::dispatch($patrol->id, $patrol->ranger_id, $patrol->created_by);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
