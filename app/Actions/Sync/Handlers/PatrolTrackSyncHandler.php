<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Ranger\RecordPatrolTrack;
use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Enums\PatrolStatus;
use App\Exceptions\PatrolConflict;
use App\Models\Patrol;
use App\Models\PatrolTrack;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class PatrolTrackSyncHandler implements SyncEntityHandler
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
            'recorded_at' => ['nullable', 'date'],
        ]);

        if ($validator->fails()) {
            return SyncResult::failed($validator->errors()->first(), 422, false);
        }

        $existing = PatrolTrack::query()->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            $ownerId = $existing->patrol?->ranger_id;
            if ((int) $ownerId !== (int) $ranger->id) {
                return SyncResult::failed('Anda tidak memiliki izin mengakses titik rute milik Ranger lain.', 403, false);
            }

            return SyncResult::duplicate($existing->id, 'Titik rute GPS sudah pernah disinkronkan.');
        }

        $patrol = $this->resolvePatrol($payload);
        if (! $patrol) {
            return SyncResult::parentMissing('Patroli induk belum tersedia di server.');
        }

        if ((int) $patrol->ranger_id !== (int) $ranger->id) {
            return SyncResult::failed('Anda tidak memiliki izin untuk menyinkronkan titik rute milik Ranger lain.', 403, false);
        }

        if ($patrol->status === PatrolStatus::Assigned) {
            return SyncResult::parentMissing('Status mulai patroli belum tersinkronisasi di server.');
        }

        try {
            $tracks = $this->recordPatrolTrack->handle($ranger, $patrol->id, [[
                'client_uuid' => $clientUuid,
                'latitude' => $payload['latitude'],
                'longitude' => $payload['longitude'],
                'recorded_at' => $payload['recorded_at'] ?? null,
            ]]);
        } catch (PatrolConflict $exception) {
            return SyncResult::failed($exception->getMessage(), 409, false);
        }

        $track = $tracks->first();

        return SyncResult::synced($track?->id, 'Titik rute GPS berhasil disinkronkan.', [
            'total_distance_km' => $patrol->fresh()?->total_distance_km,
        ]);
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
}
