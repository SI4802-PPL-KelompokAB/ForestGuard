<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Incidents\StoreIncidentReport;
use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Http\Requests\StoreIncidentRequest;
use App\Jobs\ClusterIncidentsJob;
use App\Models\Incident;
use App\Models\Observation;
use App\Models\Patrol;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class IncidentSyncHandler implements SyncEntityHandler
{
    public function __construct(private readonly StoreIncidentReport $storeIncidentReport) {}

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
        $duplicateResult = $this->checkDuplicateIncident($ranger, $clientUuid);
        if ($duplicateResult !== null) {
            return $duplicateResult;
        }

        $linkResult = $this->resolveLinkedPatrol($ranger, $payload);
        if ($linkResult instanceof SyncResult) {
            return $linkResult;
        }
        $payload = $linkResult;

        $data = $payload;
        $data['client_uuid'] = $clientUuid;
        if ($photo !== null) {
            $data['photo'] = $photo;
        }

        $requestRules = new StoreIncidentRequest;
        $validator = Validator::make($data, $requestRules->rules(), $requestRules->messages());

        if ($validator->fails()) {
            return SyncResult::failed($validator->errors()->first(), ['meta' => [
                'errors' => $validator->errors()->toArray(),
            ]]);
        }

        $incident = $this->storeIncidentReport->handle($ranger, $validator->validated(), $photo);

        DB::afterCommit(static function () use ($incident): void {
            ClusterIncidentsJob::dispatch([$incident->id]);
        });

        return SyncResult::synced($incident->id, 'Laporan insiden berhasil disinkronkan.', [
            'code' => $incident->code,
            'reported_at' => $incident->created_at?->toISOString(),
            'occurred_at' => $incident->occurred_at?->toISOString(),
            'status' => $incident->caseStatus?->name ?? 'Reported',
        ]);
    }

    private function checkDuplicateIncident(User $ranger, string $clientUuid): ?SyncResult
    {
        $existing = Incident::query()->where('client_uuid', $clientUuid)->first();
        if (! $existing) {
            return null;
        }

        if ((int) $existing->reporter_id !== (int) $ranger->id) {
            return SyncResult::failed('Anda tidak memiliki izin mengakses laporan milik pengguna lain.', ['httpStatus' => 403]);
        }

        return SyncResult::duplicate($existing->id, 'Laporan insiden sudah pernah disinkronkan.', [
            'code' => $existing->code,
            'reported_at' => $existing->created_at?->toISOString(),
            'occurred_at' => $existing->occurred_at?->toISOString(),
            'status' => 'Reported',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|SyncResult
     */
    private function resolveLinkedPatrol(User $ranger, array $payload): array|SyncResult
    {
        if (! empty($payload['source_observation_uuid']) && is_string($payload['source_observation_uuid'])) {
            $sourceObs = Observation::query()->where('client_uuid', $payload['source_observation_uuid'])->first();
            if (! $sourceObs) {
                return SyncResult::parentMissing('Observasi sumber belum tersinkronisasi di server.');
            }
            $patrol = $sourceObs->patrol;
            if ($patrol && (int) $patrol->ranger_id !== (int) $ranger->id) {
                return SyncResult::failed('Anda tidak memiliki izin menautkan observasi milik Ranger lain.', ['httpStatus' => 403]);
            }
            $payload['patrol_id'] = $patrol?->id;

            return $payload;
        }

        if (! empty($payload['patrol_id']) || ! empty($payload['patrol_client_uuid'])) {
            $patrol = $this->resolvePatrol($payload);
            if (! $patrol && ! empty($payload['patrol_client_uuid'])) {
                return SyncResult::parentMissing('Patroli terkait laporan belum tersedia di server.');
            }
            if ($patrol && (int) $patrol->ranger_id !== (int) $ranger->id) {
                return SyncResult::failed('Anda tidak memiliki izin menautkan laporan ke patroli milik Ranger lain.', ['httpStatus' => 403]);
            }
            if ($patrol) {
                $payload['patrol_id'] = $patrol->id;
            }
        }

        return $payload;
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
