<?php

namespace App\Actions\Ranger;

use App\Actions\Evidence\EvidenceUploadData;
use App\Actions\Evidence\StoreEvidence;
use App\Enums\PatrolStatus;
use App\Exceptions\PatrolConflict;
use App\Models\Evidence;
use App\Models\Observation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class StoreObservation
{
    public function __construct(private StoreEvidence $storeEvidence) {}

    /** @param array{client_uuid: string, category: string, description: string, latitude: float|string, longitude: float|string, location_recorded_at: string} $data */
    public function handle(User $ranger, int $patrolId, array $data, ?UploadedFile $photo = null): Observation
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403);
        $evidence = null;

        try {
            return DB::transaction(function () use ($ranger, $patrolId, $data, $photo, &$evidence): Observation {
                return $this->createObservation($ranger, $patrolId, $data, $photo, $evidence);
            });
        } catch (Throwable $exception) {
            $this->cleanupEvidence($evidence);
            throw $exception;
        }
    }

    /**
     * @param  array{client_uuid: string, category: string, description: string, latitude: float|string, longitude: float|string, location_recorded_at: string}  $data
     */
    private function createObservation(User $ranger, int $patrolId, array $data, ?UploadedFile $photo, ?Evidence &$evidence): Observation
    {
        $lockedRanger = User::withTrashed()->whereKey($ranger->id)->lockForUpdate()->firstOrFail();
        abort_unless($lockedRanger->isRanger() && $lockedRanger->isUsable(), 403);

        $patrol = $lockedRanger->patrols()->whereKey($patrolId)->lockForUpdate()->firstOrFail();
        $this->validatePatrolStatus($patrol);

        $existing = $this->findExistingObservation($data['client_uuid'], $patrol->id);
        if ($existing !== null) {
            return $existing;
        }

        $observation = $this->createObservationRecord($patrol, $data);

        if ($photo !== null) {
            $evidence = $this->storeEvidence->handle(new EvidenceUploadData([
                'parent' => $observation,
                'file' => $photo,
                'uploader' => $lockedRanger,
            ]));
        }

        return $observation->load('evidences');
    }

    private function validatePatrolStatus($patrol): void
    {
        if ($patrol->status !== PatrolStatus::InProgress) {
            throw new PatrolConflict('Observasi hanya dapat ditambahkan saat patroli Berlangsung.');
        }
    }

    private function findExistingObservation(string $clientUuid, int $patrolId): ?Observation
    {
        $existing = Observation::where('client_uuid', $clientUuid)->first();

        if ($existing === null) {
            return null;
        }

        if ($existing->patrol_id !== $patrolId) {
            throw new PatrolConflict('UUID observasi sudah digunakan. Muat ulang formulir.');
        }

        return $existing;
    }

    /**
     * @param  array{client_uuid: string, category: string, description: string, latitude: float|string, longitude: float|string, location_recorded_at: string}  $data
     */
    private function createObservationRecord($patrol, array $data): Observation
    {
        return $patrol->observations()->create([
            'client_uuid' => $data['client_uuid'],
            'category' => $data['category'],
            'description' => trim($data['description']),
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'location_recorded_at' => $data['location_recorded_at'],
            'observed_at' => now('UTC'),
        ]);
    }

    private function cleanupEvidence(?Evidence $evidence): void
    {
        if (! $evidence instanceof Evidence) {
            return;
        }

        try {
            Storage::disk(config('filesystems.evidence_disk', 's3'))->delete($evidence->file_path);
        } catch (Throwable $cleanupException) {
            report($cleanupException);
        }
    }
}
