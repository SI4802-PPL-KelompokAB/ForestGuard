<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Ranger\StoreObservation;
use App\Actions\Sync\Concerns\ResolvesPatrolSync;
use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Exceptions\PatrolConflict;
use App\Http\Requests\Ranger\StoreObservationRequest;
use App\Models\Observation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class ObservationSyncHandler implements SyncEntityHandler
{
    use ResolvesPatrolSync;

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
                return SyncResult::failed('Anda tidak memiliki izin mengakses observasi milik Ranger lain.', ['httpStatus' => 403]);
            }

            return SyncResult::duplicate($existing->id, 'Observasi lapangan sudah pernah disinkronkan.');
        }

        $patrolOrResult = $this->resolveAuthorizedPatrol(
            $ranger,
            $payload,
            'Anda tidak memiliki izin untuk menyinkronkan observasi milik Ranger lain.',
        );
        if ($patrolOrResult instanceof SyncResult) {
            return $patrolOrResult;
        }
        $patrol = $patrolOrResult;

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
            return SyncResult::failed($validator->errors()->first(), ['meta' => [
                'errors' => $validator->errors()->toArray(),
            ]]);
        }

        try {
            $observation = $this->storeObservation->handle(
                $ranger,
                $patrol->id,
                $validator->validated(),
                $photo,
            );
        } catch (PatrolConflict $exception) {
            return SyncResult::failed($exception->getMessage(), ['httpStatus' => 409]);
        }

        return SyncResult::synced($observation->id, 'Observasi lapangan berhasil disinkronkan.');
    }
}
