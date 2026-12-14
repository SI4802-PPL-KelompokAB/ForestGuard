<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Ranger\RecordPatrolTrack;
use App\Actions\Sync\Concerns\ResolvesPatrolSync;
use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Exceptions\PatrolConflict;
use App\Models\PatrolTrack;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class PatrolTrackSyncHandler implements SyncEntityHandler
{
    use ResolvesPatrolSync;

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
        $validationError = $this->validateCoordinatePayload($payload, [
            'recorded_at' => ['nullable', 'date'],
        ]);
        if ($validationError !== null) {
            return $validationError;
        }

        $existing = PatrolTrack::query()->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            $ownerId = $existing->patrol?->ranger_id;
            if ((int) $ownerId !== (int) $ranger->id) {
                return SyncResult::failed('Anda tidak memiliki izin mengakses titik rute milik Ranger lain.', ['httpStatus' => 403]);
            }

            return SyncResult::duplicate($existing->id, 'Titik rute GPS sudah pernah disinkronkan.');
        }

        $patrolOrResult = $this->resolveAuthorizedPatrol(
            $ranger,
            $payload,
            'Anda tidak memiliki izin untuk menyinkronkan titik rute milik Ranger lain.',
        );
        if ($patrolOrResult instanceof SyncResult) {
            return $patrolOrResult;
        }
        $patrol = $patrolOrResult;

        try {
            $tracks = $this->recordPatrolTrack->handle($ranger, $patrol->id, [[
                'client_uuid' => $clientUuid,
                'latitude' => $payload['latitude'],
                'longitude' => $payload['longitude'],
                'recorded_at' => $payload['recorded_at'] ?? null,
            ]]);
        } catch (PatrolConflict $exception) {
            return SyncResult::failed($exception->getMessage(), ['httpStatus' => 409]);
        }

        $track = $tracks->first();

        return SyncResult::synced($track?->id, 'Titik rute GPS berhasil disinkronkan.', [
            'total_distance_km' => $patrol->fresh()?->total_distance_km,
        ]);
    }
}
