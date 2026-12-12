<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Ranger\RecordPatrolTrack;
use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Enums\PatrolStatus;
use App\Models\Patrol;
use App\Models\PatrolCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PatrolCheckpointSyncHandler implements SyncEntityHandler
{
    public function __construct(private readonly RecordPatrolTrack $recordPatrolTrack) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(
        User $ranger,
        string $entityType,
        string $clientUuid,
        array $payload,
        ?UploadedFile $photo = null,
    ): SyncResult {
        $validator = Validator::make($payload, [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'visited_at' => ['nullable', 'date'],
            'planned_checkpoint_id' => ['nullable', 'integer'],
            'checkpoint_id' => ['nullable', 'integer'],
            'track_client_uuid' => ['nullable', 'uuid'],
        ]);

        if ($validator->fails()) {
            return SyncResult::failed($validator->errors()->first(), 422, false);
        }

        $patrol = $this->resolvePatrol($payload);
        if (! $patrol) {
            return SyncResult::parentMissing('Patroli induk belum tersedia di server.');
        }

        if ((int) $patrol->ranger_id !== (int) $ranger->id) {
            return SyncResult::failed('Anda tidak memiliki izin untuk menyinkronkan checkpoint milik Ranger lain.', 403, false);
        }

        if ($patrol->status === PatrolStatus::Assigned) {
            return SyncResult::parentMissing('Status mulai patroli belum tersinkronisasi di server.');
        }

        return DB::transaction(function () use ($ranger, $patrol, $payload): SyncResult {
            $planned = $this->resolvePlannedCheckpoint($patrol, $payload);
            if (! $planned) {
                return SyncResult::failed('Checkpoint penugasan tidak ditemukan pada patroli ini.', 422, false);
            }

            $locked = PatrolCheckpoint::query()->whereKey($planned->id)->lockForUpdate()->firstOrFail();
            if ($locked->visited_at !== null) {
                return SyncResult::duplicate($locked->id, 'Kunjungan checkpoint sudah tercatat sebelumnya.');
            }

            $visitedAt = ! empty($payload['visited_at'])
                ? CarbonImmutable::parse((string) $payload['visited_at'], 'UTC')
                : now('UTC');

            $locked->update([
                'visited_at' => $visitedAt,
                'latitude' => $payload['latitude'],
                'longitude' => $payload['longitude'],
            ]);

            if ($patrol->status === PatrolStatus::InProgress) {
                $this->recordPatrolTrack->handle($ranger, $patrol->id, [[
                    'client_uuid' => ! empty($payload['track_client_uuid']) ? (string) $payload['track_client_uuid'] : (string) Str::uuid(),
                    'latitude' => $locked->latitude,
                    'longitude' => $locked->longitude,
                    'recorded_at' => $visitedAt->toISOString(),
                ]]);
            }

            return SyncResult::synced($locked->id, 'Kunjungan checkpoint berhasil disinkronkan.');
        }, 3);
    }

    /** @param array<string, mixed> $payload */
    private function resolvePatrol(array $payload): ?Patrol
    {
        if (! empty($payload['patrol_id']) && is_numeric($payload['patrol_id'])) {
            $patrol = Patrol::query()->find((int) $payload['patrol_id']);
            if ($patrol) {
                return $patrol;
            }
        }

        if (! empty($payload['patrol_client_uuid']) && is_string($payload['patrol_client_uuid'])) {
            return Patrol::query()->where('client_uuid', $payload['patrol_client_uuid'])->first();
        }

        return null;
    }

    /** @param array<string, mixed> $payload */
    private function resolvePlannedCheckpoint(Patrol $patrol, array $payload): ?PatrolCheckpoint
    {
        if (! empty($payload['planned_checkpoint_id']) && is_numeric($payload['planned_checkpoint_id'])) {
            $planned = $patrol->patrolCheckpoints()->whereKey((int) $payload['planned_checkpoint_id'])->first();
            if ($planned) {
                return $planned;
            }
        }

        if (! empty($payload['checkpoint_id']) && is_numeric($payload['checkpoint_id'])) {
            return $patrol->patrolCheckpoints()->where('checkpoint_id', (int) $payload['checkpoint_id'])->first();
        }

        return null;
    }
}
