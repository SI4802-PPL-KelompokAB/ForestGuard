<?php

namespace App\Services;

use App\Actions\Ranger\RecordPatrolCheckpoint;
use App\Actions\Ranger\RecordPatrolTrack;
use App\Actions\Ranger\TransitionPatrol;
use App\Enums\PatrolStatus;
use App\Enums\SyncRecordStatus;
use App\Models\CaseStatus;
use App\Models\Evidence;
use App\Models\Incident;
use App\Models\Observation;
use App\Models\Patrol;
use App\Models\PatrolCheckpoint;
use App\Models\SyncRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SyncRecordProcessor
{
    public function process(SyncRecord $record): SyncRecord
    {
        if ($record->status === SyncRecordStatus::Synced) {
            return $record;
        }

        $record->forceFill([
            'status' => SyncRecordStatus::Pending,
            'attempts' => $record->attempts + 1,
            'last_attempt_at' => now(),
            'error_message' => null,
        ])->save();

        try {
            $entity = DB::transaction(fn (): Model => $this->persistEntity($record));

            $record->forceFill([
                'entity_id' => $entity->getKey(),
                'status' => SyncRecordStatus::Synced,
                'synced_at' => now(),
                'error_message' => null,
            ])->save();
        } catch (Throwable $exception) {
            $record->forceFill([
                'status' => SyncRecordStatus::Failed,
                'error_message' => Str::limit($exception->getMessage(), 2000, ''),
            ])->save();
        }

        return $record->fresh();
    }

    private function persistEntity(SyncRecord $record): Model
    {
        return match ($record->entity_type) {
            'incident' => $this->persistIncident($record),
            'observation' => $this->persistObservation($record),
            'patrol' => $this->persistPatrol($record),
            'patrol_start' => $this->persistPatrolStart($record),
            'patrol_finish' => $this->persistPatrolFinish($record),
            'patrol_checkpoint' => $this->persistPatrolCheckpoint($record),
            'patrol_track' => $this->persistPatrolTrack($record),
            'evidence' => $this->persistEvidence($record),
            default => throw ValidationException::withMessages([
                'entity_type' => 'Jenis data sinkronisasi tidak didukung.',
            ]),
        };
    }

    private function persistIncident(SyncRecord $record): Incident
    {
        $payload = $this->payload($record, [
            'incident_type_id', 'forest_area_id', 'description', 'latitude', 'longitude', 'occurred_at',
        ]);

        $existing = Incident::query()->where('client_uuid', $record->client_uuid)->first();

        if ($existing !== null) {
            $this->ensureOwnership($existing, $record->user_id, 'reporter_id');

            return $existing;
        }

        return $this->createIncident($record, $payload);
    }

    private function createIncident(SyncRecord $record, array $payload): Incident
    {
        $statusId = $this->resolveIncidentStatusId($payload);

        return Incident::query()->create([
            'code' => $payload['code'] ?? 'INC-OFF-'.Str::upper(Str::random(10)),
            'client_uuid' => $record->client_uuid,
            'reporter_id' => $record->user_id,
            'incident_type_id' => $payload['incident_type_id'],
            'forest_area_id' => $payload['forest_area_id'],
            'patrol_id' => $payload['patrol_id'] ?? null,
            'risk_level_id' => $payload['risk_level_id'] ?? null,
            'case_status_id' => $statusId,
            'description' => $payload['description'],
            'latitude' => $payload['latitude'],
            'longitude' => $payload['longitude'],
            'gps_accuracy' => $payload['gps_accuracy'] ?? null,
            'occurred_at' => $payload['occurred_at'],
        ]);
    }

    private function resolveIncidentStatusId(array $payload): int
    {
        $statusId = $payload['case_status_id'] ?? CaseStatus::query()->where('name', 'Reported')->value('id');

        if ($statusId === null) {
            throw ValidationException::withMessages(['case_status_id' => 'Status awal insiden tidak tersedia.']);
        }

        return $statusId;
    }

    private function ensureOwnership(Model $model, int $userId, string $column = 'user_id'): void
    {
        abort_unless($model->getAttribute($column) === $userId, 403);
    }

    private function persistObservation(SyncRecord $record): Observation
    {
        $payload = $this->payload($record, [
            'patrol_id', 'category', 'description', 'latitude', 'longitude', 'observed_at',
        ]);
        $patrol = Patrol::query()->whereKey($payload['patrol_id'])->where('ranger_id', $record->user_id)->firstOrFail();
        $existing = Observation::query()->where('client_uuid', $record->client_uuid)->first();

        if ($existing !== null) {
            $this->ensureOwnership($existing, $patrol->id, 'patrol_id');

            return $existing;
        }

        return $patrol->observations()->create([
            'client_uuid' => $record->client_uuid,
            'category' => $payload['category'],
            'description' => trim($payload['description']),
            'latitude' => $payload['latitude'],
            'longitude' => $payload['longitude'],
            'observed_at' => $payload['observed_at'],
            'location_recorded_at' => $payload['location_recorded_at'] ?? null,
        ]);
    }

    private function persistPatrol(SyncRecord $record): Patrol
    {
        abort_unless($record->user->isRanger(), 403);
        $payload = $this->payload($record, ['forest_area_id', 'scheduled_at']);
        $existing = Patrol::query()->where('client_uuid', $record->client_uuid)->first();

        if ($existing !== null) {
            $this->ensureOwnership($existing, $record->user_id, 'ranger_id');

            return $existing;
        }

        return Patrol::query()->create([
            'code' => $payload['code'] ?? 'P-OFF-'.Str::upper(Str::random(10)),
            'client_uuid' => $record->client_uuid,
            'ranger_id' => $record->user_id,
            'forest_area_id' => $payload['forest_area_id'],
            'created_by' => $record->user_id,
            'scheduled_at' => $payload['scheduled_at'],
            'status' => $payload['status'] ?? PatrolStatus::Assigned,
            'created_at' => now(),
        ]);
    }

    private function persistPatrolStart(SyncRecord $record): Patrol
    {
        $payload = $this->payload($record, ['patrol_id']);
        $patrol = $record->user->patrols()->findOrFail($payload['patrol_id']);

        if ($patrol->status === PatrolStatus::InProgress) {
            return $patrol;
        }

        return app(TransitionPatrol::class)->handle($record->user, $patrol->id, PatrolStatus::InProgress);
    }

    private function persistPatrolFinish(SyncRecord $record): Patrol
    {
        $payload = $this->payload($record, ['patrol_id']);
        $patrol = $record->user->patrols()->findOrFail($payload['patrol_id']);

        if ($patrol->status === PatrolStatus::Completed) {
            return $patrol;
        }

        return app(TransitionPatrol::class)->handle($record->user, $patrol->id, PatrolStatus::Completed);
    }

    private function persistPatrolCheckpoint(SyncRecord $record): PatrolCheckpoint
    {
        $payload = $this->payload($record, ['patrol_id', 'planned_checkpoint_id', 'latitude', 'longitude']);
        $patrol = Patrol::query()->whereKey($payload['patrol_id'])->where('ranger_id', $record->user_id)->firstOrFail();
        $existing = PatrolCheckpoint::query()->where('client_uuid', $record->client_uuid)->first();

        if ($existing !== null) {
            $this->ensureOwnership($existing, $patrol->id, 'patrol_id');

            return $existing;
        }

        return $this->createPatrolCheckpoint($record, $patrol, $payload);
    }

    private function createPatrolCheckpoint(SyncRecord $record, Patrol $patrol, array $payload): PatrolCheckpoint
    {
        $checkpoint = app(RecordPatrolCheckpoint::class)->handle(
            $record->user,
            $patrol->id,
            (int) $payload['planned_checkpoint_id'],
            [
                'latitude' => $payload['latitude'],
                'longitude' => $payload['longitude'],
            ],
        );

        $checkpoint->forceFill(['client_uuid' => $record->client_uuid])->save();

        return $checkpoint;
    }

    private function persistPatrolTrack(SyncRecord $record): Model
    {
        $payload = $this->payload($record, ['patrol_id', 'latitude', 'longitude']);
        $tracks = app(RecordPatrolTrack::class)->handle($record->user, (int) $payload['patrol_id'], [[
            'client_uuid' => $record->client_uuid,
            'latitude' => $payload['latitude'],
            'longitude' => $payload['longitude'],
            'recorded_at' => $payload['recorded_at'] ?? null,
        ]]);

        return $tracks->firstOrFail();
    }

    private function persistEvidence(SyncRecord $record): Evidence
    {
        $payload = $this->payload($record, ['uploaded_by', 'file_path', 'mime_type', 'file_size']);
        $existing = Evidence::query()->where('client_uuid', $record->client_uuid)->first();

        if ($existing !== null) {
            $this->ensureOwnership($existing, $record->user_id, 'uploaded_by');

            return $existing;
        }

        abort_unless(($payload['uploaded_by'] ?? $record->user_id) === $record->user_id, 403);

        return Evidence::query()->create([
            ...$payload,
            'client_uuid' => $record->client_uuid,
            'uploaded_by' => $record->user_id,
        ]);
    }

    /** @param list<string> $required */
    private function payload(SyncRecord $record, array $required): array
    {
        $payload = is_array($record->payload) ? $record->payload : [];
        $missing = collect($required)
            ->filter(fn (string $key): bool => ! array_key_exists($key, $payload) || $payload[$key] === '')
            ->values()
            ->all();

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'payload' => 'Payload sinkronisasi belum lengkap: '.implode(', ', $missing).'.',
            ]);
        }

        return $payload;
    }
}
