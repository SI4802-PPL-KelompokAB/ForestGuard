<?php

namespace App\Actions\Sync\Concerns;

use App\Actions\Sync\SyncResult;
use App\Enums\PatrolStatus;
use App\Models\Patrol;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

trait ResolvesPatrolSync
{
    /**
     * Memvalidasi payload koordinat sinkronisasi dan mengembalikan hasil error jika gagal.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $extraRules
     */
    protected function validateCoordinatePayload(array $payload, array $extraRules = []): ?SyncResult
    {
        $validator = Validator::make($payload, array_merge([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], $extraRules));

        if ($validator->fails()) {
            return SyncResult::failed($validator->errors()->first(), 422, false);
        }

        return null;
    }

    /**
     * Memvalidasi kepemilikan dan status awal patroli induk untuk payload sinkronisasi.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function resolveAuthorizedPatrol(User $ranger, array $payload, string $forbiddenMessage): Patrol|SyncResult
    {
        $patrol = $this->resolvePatrol($payload);
        if (! $patrol) {
            return SyncResult::parentMissing('Patroli induk belum tersedia di server.');
        }

        if ((int) $patrol->ranger_id !== (int) $ranger->id) {
            return SyncResult::failed($forbiddenMessage, 403, false);
        }

        if ($patrol->status === PatrolStatus::Assigned) {
            return SyncResult::parentMissing('Status mulai patroli belum tersinkronisasi di server.');
        }

        return $patrol;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function resolvePatrol(array $payload): ?Patrol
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
