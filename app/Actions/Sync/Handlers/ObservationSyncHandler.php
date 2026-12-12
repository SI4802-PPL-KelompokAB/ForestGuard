<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Ranger\StoreObservation;
use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Enums\PatrolStatus;
use App\Exceptions\PatrolConflict;
use App\Http\Requests\Ranger\StoreObservationRequest;
use App\Models\Observation;
use App\Models\Patrol;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class ObservationSyncHandler implements SyncEntityHandler
{
    public function __construct(private readonly StoreObservation $storeObservation) {}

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
        $existing = Observation::query()->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            $ownerId = $existing->patrol?->ranger_id;
            if ((int) $ownerId !== (int) $ranger->id) {
                return SyncResult::failed('Anda tidak memiliki izin mengakses observasi milik Ranger lain.', 403, false);
            }

            return SyncResult::duplicate($existing->id, 'Observasi lapangan sudah pernah disinkronkan.');
        }

        $patrol = $this->resolvePatrol($payload);
        if (! $patrol) {
            return SyncResult::parentMissing('Patroli induk belum tersedia di server.');
        }

        if ((int) $patrol->ranger_id !== (int) $ranger->id) {
            return SyncResult::failed('Anda tidak memiliki izin untuk menyinkronkan observasi milik Ranger lain.', 403, false);
        }

        if ($patrol->status === PatrolStatus::Assigned) {
            return SyncResult::parentMissing('Status mulai patroli belum tersinkronisasi di server.');
        }

        $data = $payload;
        $data['client_uuid'] = $clientUuid;
        if (isset($data['description']) && is_string($data['description'])) {
            $data['description'] = trim($data['description']);
        }
        if ($photo !== null) {
            $data['photo'] = $photo;
        }

        $requestRules = new StoreObservationRequest;
        $validator = Validator::make($data, $requestRules->rules(), $requestRules->messages());

        if ($validator->fails()) {
            return SyncResult::failed($validator->errors()->first(), 422, false, [
                'errors' => $validator->errors()->toArray(),
            ]);
        }

        try {
            $observation = $this->storeObservation->handle(
                $ranger,
                $patrol->id,
                $validator->validated(),
                $photo,
            );
        } catch (PatrolConflict $exception) {
            return SyncResult::failed($exception->getMessage(), 409, false);
        }

        return SyncResult::synced($observation->id, 'Observasi lapangan berhasil disinkronkan.');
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
