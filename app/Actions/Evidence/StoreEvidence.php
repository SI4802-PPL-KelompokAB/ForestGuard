<?php

namespace App\Actions\Evidence;

use App\Exceptions\InvalidImageException;
use App\Models\Evidence;
use App\Models\Incident;
use App\Models\InvestigationUpdate;
use App\Models\Observation;
use App\Models\User;
use App\Support\ImageProcessor;
use App\Support\ProcessedImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class StoreEvidence
{
    /**
     * Menyimpan bukti foto lapangan beserta metadata dan perlindungan rollback berkas.
     *
     * @throws ValidationException
     * @throws Throwable
     */
    public function handle(
        Incident|Observation|InvestigationUpdate $parent,
        UploadedFile $file,
        User $uploader,
        ?string $clientUuid = null,
        ?float $browserLatitude = null,
        ?float $browserLongitude = null,
        string $fileField = 'photo'
    ): Evidence {
        $this->validateUploaderStatus($uploader);

        $existing = $this->findExistingByClientUuid($clientUuid);
        if ($existing !== null) {
            return $existing;
        }

        $processed = $this->processImage($file, $fileField);

        return $this->storeEvidenceWithRollback($parent, $uploader, $clientUuid, $browserLatitude, $browserLongitude, $processed);
    }

    private function validateUploaderStatus(User $uploader): void
    {
        if (! $uploader->isUsable()) {
            abort(403, 'Akun pengguna tidak aktif.');
        }
    }

    private function storeEvidenceWithRollback(
        Incident|Observation|InvestigationUpdate $parent,
        User $uploader,
        ?string $clientUuid,
        ?float $browserLatitude,
        ?float $browserLongitude,
        ProcessedImage $processed
    ): Evidence {
        try {
            [$finalLatitude, $finalLongitude] = $this->resolveCoordinates(
                $processed,
                $parent,
                $browserLatitude,
                $browserLongitude
            );

            return $this->uploadAndPersistEvidence($parent, $uploader, $clientUuid, $processed, $finalLatitude, $finalLongitude);
        } finally {
            $processed->cleanup();
        }
    }

    private function uploadAndPersistEvidence(
        Incident|Observation|InvestigationUpdate $parent,
        User $uploader,
        ?string $clientUuid,
        ProcessedImage $processed,
        ?float $finalLatitude,
        ?float $finalLongitude
    ): Evidence {
        $diskName = config('filesystems.evidence_disk', 's3');
        $disk = Storage::disk($diskName);
        $filePath = $this->generateStoragePath($processed->extension());
        $uploadAttempted = false;

        try {
            $this->uploadToPrivateStorage($disk, $diskName, $filePath, $processed->tempPath, $uploadAttempted);

            return $this->persistEvidenceRecord(
                $parent,
                $uploader,
                $clientUuid,
                $filePath,
                $processed,
                $finalLatitude,
                $finalLongitude
            );
        } catch (Throwable $e) {
            if ($uploadAttempted) {
                $this->rollbackUploadedFile($disk, $filePath);
            }

            throw $e;
        }
    }

    private function findExistingByClientUuid(?string $clientUuid): ?Evidence
    {
        if ($clientUuid === null || trim($clientUuid) === '') {
            return null;
        }

        return Evidence::query()->where('client_uuid', trim($clientUuid))->first();
    }

    /**
     * @throws ValidationException
     */
    private function processImage(UploadedFile $file, string $fileField): ProcessedImage
    {
        try {
            return (new ImageProcessor)->process($file);
        } catch (InvalidImageException) {
            throw ValidationException::withMessages([
                $fileField => 'Berkas gambar tidak valid atau rusak',
            ]);
        }
    }

    /**
     * Tentukan koordinat dengan urutan prioritas: EXIF -> Browser Geolocation -> Entitas Induk.
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function resolveCoordinates(
        ProcessedImage $processed,
        Incident|Observation|InvestigationUpdate $parent,
        ?float $browserLatitude,
        ?float $browserLongitude
    ): array {
        if ($processed->latitude !== null && $processed->longitude !== null) {
            return [$processed->latitude, $processed->longitude];
        }

        if ($browserLatitude !== null && $browserLongitude !== null) {
            return [(float) $browserLatitude, (float) $browserLongitude];
        }

        return $this->resolveParentCoordinates($parent);
    }

    private function generateStoragePath(string $extension): string
    {
        $year = now()->format('Y');
        $month = now()->format('m');
        $randomName = Str::random(40);

        return "evidences/{$year}/{$month}/{$randomName}.{$extension}";
    }

    private function uploadToPrivateStorage(
        Filesystem $disk,
        string $diskName,
        string $filePath,
        string $tempPath,
        bool &$uploadAttempted
    ): void {
        $stream = $this->openTempFile($tempPath);

        try {
            $uploadAttempted = true;
            $this->putFileToStorage($disk, $filePath, $stream);
            $this->enforcePrivateVisibility($disk, $diskName, $filePath);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function openTempFile(string $tempPath)
    {
        $stream = fopen($tempPath, 'r');
        if ($stream === false) {
            throw new RuntimeException('Gagal membaca berkas sementara untuk diunggah.');
        }

        return $stream;
    }

    private function putFileToStorage(Filesystem $disk, string $filePath, $stream): void
    {
        if (! $disk->put($filePath, $stream, ['visibility' => 'private'])) {
            throw new RuntimeException('Gagal menyimpan bukti foto ke storage privat.');
        }
    }

    private function enforcePrivateVisibility(Filesystem $disk, string $diskName, string $filePath): void
    {
        $disk->setVisibility($filePath, 'private');
        
        $diskConfig = config("filesystems.disks.{$diskName}", []);
        if (($diskConfig['driver'] ?? null) === 'local') {
            return;
        }
        
        if ($disk->getVisibility($filePath) !== 'private') {
            throw new RuntimeException('Bukti foto tidak dapat dipastikan tersimpan secara privat.');
        }
    }

    private function persistEvidenceRecord(
        Incident|Observation|InvestigationUpdate $parent,
        User $uploader,
        ?string $clientUuid,
        string $filePath,
        ProcessedImage $processed,
        ?float $latitude,
        ?float $longitude
    ): Evidence {
        return DB::transaction(fn () => $this->createEvidenceRecord(
            $parent,
            $uploader,
            $clientUuid,
            $filePath,
            $processed,
            $latitude,
            $longitude
        ));
    }

    private function createEvidenceRecord(
        Incident|Observation|InvestigationUpdate $parent,
        User $uploader,
        ?string $clientUuid,
        string $filePath,
        ProcessedImage $processed,
        ?float $latitude,
        ?float $longitude
    ): Evidence {
        return Evidence::query()->create($this->buildEvidenceAttributes(
            $parent,
            $uploader,
            $clientUuid,
            $filePath,
            $processed,
            $latitude,
            $longitude
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEvidenceAttributes(
        Incident|Observation|InvestigationUpdate $parent,
        User $uploader,
        ?string $clientUuid,
        string $filePath,
        ProcessedImage $processed,
        ?float $latitude,
        ?float $longitude
    ): array {
        return [
            'client_uuid' => $clientUuid ?: (string) Str::uuid(),
            ...$this->resolveParentRelationships($parent),
            'uploaded_by' => $uploader->id,
            'file_path' => $filePath,
            ...$this->buildFileMetadata($processed),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'captured_at' => $processed->capturedAt,
        ];
    }

    /**
     * @return array{incident_id: ?int, observation_id: ?int, update_id: ?int}
     */
    private function resolveParentRelationships(Incident|Observation|InvestigationUpdate $parent): array
    {
        return [
            'incident_id' => $parent instanceof Incident ? $parent->id : null,
            'observation_id' => $parent instanceof Observation ? $parent->id : null,
            'update_id' => $parent instanceof InvestigationUpdate ? $parent->id : null,
        ];
    }

    /**
     * @return array{mime_type: string, file_size: int}
     */
    private function buildFileMetadata(ProcessedImage $processed): array
    {
        return [
            'mime_type' => $processed->mimeType,
            'file_size' => $processed->fileSize,
        ];
    }

    private function rollbackUploadedFile(Filesystem $disk, string $filePath): void
    {
        try {
            $disk->delete($filePath);
        } catch (Throwable) {
            // Abaikan kesalahan penghapusan storage agar exception utama terlempar
        }
    }

    /**
     * Dapatkan koordinat dari entitas induk.
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function resolveParentCoordinates(Incident|Observation|InvestigationUpdate $parent): array
    {
        if ($parent instanceof Incident || $parent instanceof Observation) {
            $lat = $parent->latitude !== null ? (float) $parent->latitude : null;
            $lon = $parent->longitude !== null ? (float) $parent->longitude : null;

            return [$lat, $lon];
        }

        if ($parent instanceof InvestigationUpdate) {
            $incident = $parent->incident;
            if ($incident !== null) {
                $lat = $incident->latitude !== null ? (float) $incident->latitude : null;
                $lon = $incident->longitude !== null ? (float) $incident->longitude : null;

                return [$lat, $lon];
            }
        }

        return [null, null];
    }
}
