<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Evidence\StoreEvidence;
use App\Actions\Evidence\EvidenceUploadData;
use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Http\Requests\StoreEvidenceRequest;
use App\Models\Evidence;
use App\Models\Incident;
use App\Models\InvestigationUpdate;
use App\Models\Observation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class EvidenceSyncHandler implements SyncEntityHandler
{
    public function __construct(private readonly StoreEvidence $storeEvidence) {}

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
        $existing = Evidence::query()->where('client_uuid', $clientUuid)->first();
        if ($existing) {
            if ((int) $existing->uploaded_by !== (int) $ranger->id) {
                return SyncResult::failed('Anda tidak memiliki izin mengakses bukti foto milik pengguna lain.', ['httpStatus' => 403]);
            }

            return SyncResult::duplicate($existing->id, 'Bukti foto sudah pernah disinkronkan.');
        }

        $parentType = (string) ($payload['parent_type'] ?? '');
        $parent = $this->resolveParent($parentType, $payload);
        if (! $parent) {
            return SyncResult::parentMissing('Entitas induk untuk bukti foto belum tersedia di server.');
        }

        if (! $this->isOwnedByRanger($parent, $ranger)) {
            return SyncResult::failed('Anda tidak memiliki izin mengunggah bukti ke entitas milik Ranger lain.', ['httpStatus' => 403]);
        }

        $data = [
            'photo' => $photo,
            'parent_type' => $parentType,
            'parent_id' => $parent->id,
            'client_uuid' => $clientUuid,
            'latitude' => $payload['latitude'] ?? null,
            'longitude' => $payload['longitude'] ?? null,
        ];

        $requestRules = new StoreEvidenceRequest;
        $validator = Validator::make($data, $requestRules->rules(), $requestRules->messages());
        $requestRules->withValidator($validator);

        if ($validator->fails()) {
            return SyncResult::failed($validator->errors()->first(), ['meta' => [
                'errors' => $validator->errors()->toArray(),
            ]]);
        }

        /** @var UploadedFile $validatedPhoto */
        $validatedPhoto = $photo;

        $evidence = $this->storeEvidence->handle(new EvidenceUploadData([
            'parent' => $parent,
            'file' => $validatedPhoto,
            'uploader' => $ranger,
            'client_uuid' => $clientUuid,
            'browser_latitude' => isset($payload['latitude']) ? (float) $payload['latitude'] : null,
            'browser_longitude' => isset($payload['longitude']) ? (float) $payload['longitude'] : null,
        ]));

        return SyncResult::synced($evidence->id, 'Bukti foto berhasil disinkronkan.');
    }

    /** @param array<string, mixed> $payload */
    private function resolveParent(string $parentType, array $payload): Incident|Observation|InvestigationUpdate|null
    {
        $parentUuid = ! empty($payload['parent_uuid']) ? (string) $payload['parent_uuid'] : null;
        $parentId = ! empty($payload['parent_id']) && is_numeric($payload['parent_id']) ? (int) $payload['parent_id'] : null;

        return match ($parentType) {
            'incident' => $parentUuid
                ? Incident::query()->where('client_uuid', $parentUuid)->first()
                : ($parentId ? Incident::query()->find($parentId) : null),
            'observation' => $parentUuid
                ? Observation::query()->where('client_uuid', $parentUuid)->first()
                : ($parentId ? Observation::query()->find($parentId) : null),
            'investigation_update' => $parentUuid
                ? InvestigationUpdate::query()->where('client_uuid', $parentUuid)->first()
                : ($parentId ? InvestigationUpdate::query()->find($parentId) : null),
            default => null,
        };
    }

    private function isOwnedByRanger(Incident|Observation|InvestigationUpdate $parent, User $ranger): bool
    {
        if ($parent instanceof Observation) {
            return (int) $parent->patrol?->ranger_id === (int) $ranger->id;
        }

        if ($parent instanceof Incident) {
            return (int) $parent->reporter_id === (int) $ranger->id
                || (int) $parent->patrol?->ranger_id === (int) $ranger->id;
        }

        return (int) $parent->ranger_id === (int) $ranger->id;
    }
}
