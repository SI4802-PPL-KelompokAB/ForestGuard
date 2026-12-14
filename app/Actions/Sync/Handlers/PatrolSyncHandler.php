<?php

namespace App\Actions\Sync\Handlers;

use App\Actions\Sync\Contracts\SyncEntityHandler;
use App\Actions\Sync\SyncResult;
use App\Enums\PatrolStatus;
use App\Models\Patrol;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class PatrolSyncHandler implements SyncEntityHandler
{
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
        $patrol = $this->resolvePatrol($payload);
        if (! $patrol) {
            return SyncResult::parentMissing('Patroli tidak ditemukan di server.');
        }

        if ((int) $patrol->ranger_id !== (int) $ranger->id) {
            return SyncResult::failed('Anda tidak memiliki izin untuk menyinkronkan patroli milik Ranger lain.', 403, false);
        }

        $targetValue = $this->resolveTargetStatus($entityType, $payload);
        $target = $targetValue ? PatrolStatus::tryFrom($targetValue) : null;
        if (! $target || ! in_array($target, [PatrolStatus::InProgress, PatrolStatus::Completed], true)) {
            return SyncResult::failed('Status transisi patroli tidak valid.', 422, false);
        }

        return DB::transaction(function () use ($ranger, $patrol, $target, $payload): SyncResult {
            $lockedRanger = User::withTrashed()->whereKey($ranger->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedRanger->isRanger() && $lockedRanger->isUsable(), 403);

            $locked = Patrol::query()->whereKey($patrol->id)->lockForUpdate()->firstOrFail();

            return $target === PatrolStatus::InProgress
                ? $this->transitionToInProgress($lockedRanger, $locked, $payload)
                : $this->transitionToCompleted($locked, $payload);
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function transitionToInProgress(User $lockedRanger, Patrol $locked, array $payload): SyncResult
    {
        if ($locked->status === PatrolStatus::InProgress) {
            return SyncResult::duplicate($locked->id, 'Patroli sudah berstatus Berlangsung.', ['status' => $locked->status->value]);
        }
        if ($locked->status === PatrolStatus::Completed) {
            return SyncResult::duplicate($locked->id, 'Patroli sudah selesai sebelumnya.', ['status' => $locked->status->value]);
        }

        $otherActive = Patrol::query()
            ->where('ranger_id', $lockedRanger->id)
            ->where('status', PatrolStatus::InProgress)
            ->whereKeyNot($locked->id)
            ->lockForUpdate()
            ->first();

        if ($otherActive) {
            return SyncResult::failed(
                "Selesaikan patroli yang sedang berlangsung ({$otherActive->code}) sebelum memulai tugas lain.",
                409,
                false,
            );
        }

        $locked->status = PatrolStatus::InProgress;
        $locked->started_at = $this->parseTimestamp($payload['started_at'] ?? null) ?? now('UTC');
        $locked->ended_at = null;
        $locked->save();

        return SyncResult::synced($locked->id, 'Status mulai patroli berhasil disinkronkan.', [
            'status' => $locked->status->value,
            'started_at' => $locked->started_at?->toISOString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function transitionToCompleted(Patrol $locked, array $payload): SyncResult
    {
        if ($locked->status === PatrolStatus::Completed) {
            return SyncResult::duplicate($locked->id, 'Patroli sudah berstatus Selesai.', ['status' => $locked->status->value]);
        }

        if ($locked->status === PatrolStatus::Assigned) {
            $locked->started_at = $this->parseTimestamp($payload['started_at'] ?? null) ?? now('UTC');
        }

        $endedAt = $this->parseTimestamp($payload['ended_at'] ?? null) ?? now('UTC');
        if ($locked->started_at && $endedAt->lessThan($locked->started_at)) {
            $endedAt = now('UTC');
        }

        $locked->status = PatrolStatus::Completed;
        $locked->ended_at = $endedAt;
        $locked->save();

        return SyncResult::synced($locked->id, 'Status selesai patroli berhasil disinkronkan.', [
            'status' => $locked->status->value,
            'started_at' => $locked->started_at?->toISOString(),
            'ended_at' => $locked->ended_at?->toISOString(),
        ]);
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

    /** @param array<string, mixed> $payload */
    private function resolveTargetStatus(string $entityType, array $payload): ?string
    {
        if ($entityType === 'patrol_start') {
            return PatrolStatus::InProgress->value;
        }
        if ($entityType === 'patrol_finish') {
            return PatrolStatus::Completed->value;
        }

        return isset($payload['status']) ? (string) $payload['status'] : null;
    }

    private function parseTimestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }
}
