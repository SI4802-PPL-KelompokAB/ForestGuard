<?php

namespace App\Actions\Sync;

use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\Handlers\EvidenceSyncHandler;
use App\Actions\Sync\Handlers\IncidentSyncHandler;
use App\Actions\Sync\Handlers\ObservationSyncHandler;
use App\Actions\Sync\Handlers\PatrolCheckpointSyncHandler;
use App\Actions\Sync\Handlers\PatrolSyncHandler;
use App\Actions\Sync\Handlers\PatrolTrackSyncHandler;
use App\Enums\SyncRecordStatus;
use App\Models\SyncRecord;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class SyncRecordService
{
    public function __construct(
        private readonly PatrolSyncHandler $patrolHandler,
        private readonly PatrolCheckpointSyncHandler $checkpointHandler,
        private readonly PatrolTrackSyncHandler $trackHandler,
        private readonly ObservationSyncHandler $observationHandler,
        private readonly IncidentSyncHandler $incidentHandler,
        private readonly EvidenceSyncHandler $evidenceHandler,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function sync(
        User $ranger,
        string $entityType,
        string $clientUuid,
        array $payload,
        ?UploadedFile $photo = null,
    ): SyncResult {
        abort_unless(($ranger->isRanger() || $ranger->isCitizen()) && $ranger->isUsable(), 403);

        if ($ranger->isCitizen() && ! in_array($entityType, ['incident', 'evidence'], true)) {
            return SyncResult::failed('Citizen hanya dapat menyinkronkan laporan insiden.', ['httpStatus' => 403]);
        }

        $existingLedger = SyncRecord::query()->where('client_uuid', $clientUuid)->first();
        if ($existingLedger) {
            if ((int) $existingLedger->user_id !== (int) $ranger->id) {
                return SyncResult::failed('Client UUID tidak valid atau milik pengguna lain.', ['httpStatus' => 403]);
            }

            if ($existingLedger->status === SyncRecordStatus::Synced) {
                return SyncResult::duplicate($existingLedger->entity_id, 'Data sudah pernah disinkronkan (idempoten).');
            }
        }

        $handler = $this->resolveHandler($entityType);
        if (! $handler) {
            return $this->recordResult(
                $ranger,
                $existingLedger,
                $entityType,
                $clientUuid,
                $payload,
                SyncResult::failed("Tipe entitas '{$entityType}' tidak didukung untuk sinkronisasi."),
            );
        }

        try {
            $result = $handler->handle($ranger, $entityType, $clientUuid, $payload, $photo);
        } catch (ValidationException $exception) {
            $firstMessage = collect($exception->errors())->flatten()->first() ?: 'Validasi data sinkronisasi gagal.';
            $result = SyncResult::failed((string) $firstMessage, ['meta' => ['errors' => $exception->errors()]]);
        } catch (UniqueConstraintViolationException $exception) {
            $result = SyncResult::duplicate($existingLedger?->entity_id, 'Data duplikat terdeteksi dan diabaikan (idempoten).');
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                $result = SyncResult::duplicate($existingLedger?->entity_id, 'Data duplikat terdeteksi dan diabaikan (idempoten).');
            } else {
                Log::error('Kesalahan basis data saat sinkronisasi.', [
                    'user_id' => $ranger->id,
                    'client_uuid' => $clientUuid,
                    'entity_type' => $entityType,
                    'error_class' => $exception::class,
                ]);
                $result = SyncResult::failed('Terjadi kesalahan server saat menyimpan data. Silakan coba lagi.', ['httpStatus' => 500, 'retryable' => true]);
            }
        } catch (Throwable $exception) {
            Log::error('Kesalahan tidak terduga saat sinkronisasi.', [
                'user_id' => $ranger->id,
                'client_uuid' => $clientUuid,
                'entity_type' => $entityType,
                'error_class' => $exception::class,
            ]);
            $result = SyncResult::failed('Terjadi kesalahan server saat memproses sinkronisasi. Silakan coba lagi.', ['httpStatus' => 500, 'retryable' => true]);
        }

        return $this->recordResult($ranger, $existingLedger, $entityType, $clientUuid, $payload, $result);
    }

    private function resolveHandler(string $entityType): ?SyncEntityHandler
    {
        return match ($entityType) {
            'patrol', 'patrol_start', 'patrol_finish' => $this->patrolHandler,
            'patrol_checkpoint' => $this->checkpointHandler,
            'patrol_track' => $this->trackHandler,
            'observation' => $this->observationHandler,
            'incident' => $this->incidentHandler,
            'evidence' => $this->evidenceHandler,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordResult(
        User $ranger,
        ?SyncRecord $existingLedger,
        string $entityType,
        string $clientUuid,
        array $payload,
        SyncResult $result,
    ): SyncResult {
        $sanitizedPayload = $this->sanitizePayload($payload);
        $now = now('UTC');

        $ledgerStatus = match ($result->status) {
            'synced', 'duplicate' => SyncRecordStatus::Synced,
            'parent_missing' => SyncRecordStatus::Pending,
            default => SyncRecordStatus::Failed,
        };

        $attributes = [
            'user_id' => $ranger->id,
            'entity_type' => $entityType,
            'entity_id' => $result->entityId ?? $existingLedger?->entity_id,
            'payload' => $sanitizedPayload,
            'status' => $ledgerStatus,
            'attempts' => ($existingLedger?->attempts ?? 0) + 1,
            'last_attempt_at' => $now,
            'synced_at' => $ledgerStatus === SyncRecordStatus::Synced ? ($existingLedger?->synced_at ?? $now) : null,
            'error_message' => $ledgerStatus === SyncRecordStatus::Synced ? null : $result->message,
        ];

        try {
            if ($existingLedger) {
                $existingLedger->update($attributes);
            } else {
                SyncRecord::query()->create(['client_uuid' => $clientUuid] + $attributes);
            }
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                Log::warning('Gagal memperbarui ledger sync_records.', [
                    'user_id' => $ranger->id,
                    'client_uuid' => $clientUuid,
                    'entity_type' => $entityType,
                ]);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitizePayload(array $payload): array
    {
        unset($payload['photo'], $payload['file'], $payload['evidence'], $payload['user_id'], $payload['_token']);

        return $payload;
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return in_array($sqlState, ['23000', '23505'], true) || in_array($driverCode, [1062, 19], true);
    }
}
