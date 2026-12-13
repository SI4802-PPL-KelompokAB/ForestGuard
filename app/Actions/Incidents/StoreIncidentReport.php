<?php

namespace App\Actions\Incidents;

use App\Models\CaseStatus;
use App\Models\Evidence;
use App\Models\Incident;
use App\Models\StatusHistory;
use App\Models\User;
use App\Support\NotificationDispatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class StoreIncidentReport
{
    public function __construct(
        private readonly NotificationDispatcher $notificationDispatcher,
    ) {}

    /**
     * Store a new incident report with its photo evidence and initial status history.
     *
     * @param  array<string, mixed>  $validated
     */
    public function handle(User $reporter, array $validated, UploadedFile $photo): Incident
    {
        $this->authorizeReporter($reporter);

        $existing = $this->findExistingIncident($validated['client_uuid']);
        if ($existing) {
            return $existing;
        }

        $filePath = $this->storePhotoEvidence($photo);

        return $this->persistIncidentWithRollback($reporter, $validated, $photo, $filePath);
    }

    private function authorizeReporter(User $reporter): void
    {
        abort_unless($reporter->isUsable(), 403, 'Akun pengguna tidak aktif.');
    }

    private function findExistingIncident(string $clientUuid): ?Incident
    {
        return Incident::with(['evidences', 'caseStatus', 'statusHistories', 'incidentType', 'forestArea'])
            ->where('client_uuid', $clientUuid)
            ->first();
    }

    private function storePhotoEvidence(UploadedFile $photo): string
    {
        $diskName = config('filesystems.evidence_disk', 's3');
        $filePath = $photo->store('evidences/incident-reports', ['disk' => $diskName, 'visibility' => 'private']);

        if ($filePath === false) {
            throw new RuntimeException('Gagal menyimpan bukti foto ke storage privat.');
        }

        return $filePath;
    }

    private function persistIncidentWithRollback(
        User $reporter,
        array $validated,
        UploadedFile $photo,
        string $filePath
    ): Incident {
        $diskName = config('filesystems.evidence_disk', 's3');
        $fileSize = $photo->getSize();
        $mimeType = $photo->getMimeType() ?: 'image/jpeg';

        try {
            return $this->persist($reporter, $validated, $filePath, $fileSize, $mimeType);
        } catch (Throwable $exception) {
            rescue(fn () => Storage::disk($diskName)->delete($filePath));

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function persist(User $reporter, array $validated, string $filePath, int $fileSize, string $mimeType): Incident
    {
        return DB::transaction(function () use ($reporter, $validated, $filePath, $fileSize, $mimeType): Incident {
            $reportedStatus = CaseStatus::where('name', 'Reported')->firstOrFail();
            $code = $this->generateUniqueCode();

            $incident = $this->createIncident($reporter, $validated, $reportedStatus, $code);
            $this->createEvidence($incident, $reporter, $validated, $filePath, $fileSize, $mimeType);
            $this->createStatusHistory($incident, $reportedStatus, $reporter);

            $this->notificationDispatcher->incidentReported($incident);

            return $incident->fresh(['evidences', 'caseStatus', 'statusHistories', 'incidentType', 'forestArea']);
        });
    }

    private function createIncident(User $reporter, array $validated, CaseStatus $reportedStatus, string $code): Incident
    {
        return Incident::create([
            'code' => $code,
            'client_uuid' => $validated['client_uuid'],
            'reporter_id' => $reporter->id,
            'incident_type_id' => $validated['incident_type_id'],
            'forest_area_id' => $validated['forest_area_id'],
            'patrol_id' => $validated['patrol_id'] ?? null,
            'case_status_id' => $reportedStatus->id,
            'description' => $validated['description'],
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'gps_accuracy' => $validated['gps_accuracy'] ?? null,
            'occurred_at' => $validated['occurred_at'],
        ]);
    }

    private function createEvidence(
        Incident $incident,
        User $reporter,
        array $validated,
        string $filePath,
        int $fileSize,
        string $mimeType
    ): Evidence {
        return Evidence::create([
            'client_uuid' => (string) Str::uuid(),
            'incident_id' => $incident->id,
            'observation_id' => null,
            'update_id' => null,
            'uploaded_by' => $reporter->id,
            'file_path' => $filePath,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'captured_at' => $validated['occurred_at'],
        ]);
    }

    private function createStatusHistory(Incident $incident, CaseStatus $reportedStatus, User $reporter): StatusHistory
    {
        return StatusHistory::create([
            'incident_id' => $incident->id,
            'from_status_id' => null,
            'to_status_id' => $reportedStatus->id,
            'changed_by' => $reporter->id,
            'note' => 'Laporan insiden berhasil dibuat',
            'changed_at' => now(),
        ]);
    }

    /**
     * Generate unique incident code.
     */
    protected function generateUniqueCode(): string
    {
        $prefix = 'INC-'.now()->format('Ym').'-';

        do {
            $number = str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);
            $candidate = $prefix.$number;
        } while (Incident::where('code', $candidate)->exists());

        return $candidate;
    }
}
