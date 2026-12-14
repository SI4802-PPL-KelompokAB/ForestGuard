<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentCluster;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IncidentClusterCorrectionService
{
    public function __construct(private readonly IncidentClusteringService $clustering) {}

    /**
     * @param  array{operation: string, target_cluster_id?: int|string|null, incident_ids?: list<int|string>, revision: int|string, confirmation?: string|null, ranger_id?: int|string|null}  $data
     * @return array{cluster: IncidentCluster|null}|array{preview: array}
     */
    public function apply(User $actor, int $sourceId, array $data): array
    {
        abort_unless($actor->isAdmin() && $actor->isUsable(), 403);

        return $this->clustering->withRevisionLock(function (int $revision) use ($actor, $sourceId, $data): array {
            $this->validateRevision($revision, $data);

            $operation = $data['operation'];
            $source = $this->findActiveSourceCluster($sourceId);
            $target = $this->resolveTargetCluster($operation, $source, $data['target_cluster_id'] ?? null);

            $sourceMembers = $source->incidents()->allRelatedIds()->all();
            $selected = $this->resolveSelectedIncidents($operation, $sourceMembers, $data['incident_ids'] ?? []);
            $affected = $this->gatherAffectedIncidents($sourceMembers, $target);

            [$assignments, $snapshot] = $this->lockAndSnapshotAffected($affected, $source, $target);
            $leadCluster = $this->determineLeadCluster($target, $source, [
                'selected' => $selected,
                'sourceMembers' => $sourceMembers,
            ]);

            $context = new IncidentClusterCorrectionContext([
                'actor' => $actor,
                'revision' => $revision,
                'operation' => $operation,
                'source' => $source,
                'target' => $target,
                'selected' => $selected,
                'affected' => $affected,
                'snapshot' => $snapshot,
                'assignments' => $assignments,
                'leadCluster' => $leadCluster,
                'data' => $data,
            ]);

            $confirmationResult = $this->handleConfirmation($context);

            if (isset($confirmationResult['preview'])) {
                return $confirmationResult;
            }

            return $this->commitCorrection($context, $confirmationResult['lead']);
        });
    }

    /**
     * @param  array{revision: int|string}  $data
     */
    private function validateRevision(int $revision, array $data): void
    {
        if ($revision !== (int) $data['revision']) {
            throw ValidationException::withMessages(['revision' => 'Data cluster sudah berubah. Tinjau ulang sebelum menyimpan.']);
        }
    }

    /**
     * @param  list<int>  $sourceMembers
     * @return list<int>
     */
    private function gatherAffectedIncidents(array $sourceMembers, ?IncidentCluster $target): array
    {
        return array_merge($sourceMembers, $target?->incidents()->allRelatedIds()->all() ?? []);
    }

    /**
     * @param  list<int>  $selected
     * @param  list<int>  $sourceMembers
     */
    /**
     * @param  array{selected: list<int>, sourceMembers: list<int>}  $selection
     */
    private function determineLeadCluster(?IncidentCluster $target, IncidentCluster $source, array $selection): ?IncidentCluster
    {
        return $target ?? (count($selection['selected']) < count($selection['sourceMembers']) ? $source : null);
    }

    private function findActiveSourceCluster(int $sourceId): IncidentCluster
    {
        $source = IncidentCluster::query()->availableForReview()->with('leadRanger')->find($sourceId);
        if ($source === null) {
            throw ValidationException::withMessages(['revision' => 'Cluster sumber sudah tidak aktif. Buka daftar cluster terbaru.']);
        }

        return $source;
    }

    private function resolveTargetCluster(string $operation, IncidentCluster $source, int|string|null $targetClusterId): ?IncidentCluster
    {
        if ($operation === 'split') {
            return null;
        }

        $target = IncidentCluster::query()->availableForReview()->with('leadRanger')->whereKeyNot($source->id)->find($targetClusterId);
        if ($target === null) {
            throw ValidationException::withMessages(['target_cluster_id' => 'Pilih cluster tujuan aktif yang berbeda dari sumber.']);
        }

        if ($operation === 'merge' && $this->clustering->distanceKm(
            (float) $source->centroid_latitude,
            (float) $source->centroid_longitude,
            (float) $target->centroid_latitude,
            (float) $target->centroid_longitude,
        ) > (float) config('incident_clustering.radius_km')) {
            throw ValidationException::withMessages(['target_cluster_id' => 'Cluster tujuan berada di luar ambang kedekatan.']);
        }

        return $target;
    }

    /**
     * @param  list<int>  $sourceMembers
     * @param  list<int|string>  $incidentIds
     * @return list<int>
     */
    private function resolveSelectedIncidents(string $operation, array $sourceMembers, array $incidentIds): array
    {
        $selected = $operation === 'merge' ? $sourceMembers : array_map('intval', $incidentIds);
        if (array_diff($selected, $sourceMembers) !== []) {
            throw ValidationException::withMessages(['incident_ids' => 'Semua laporan yang dipilih harus berasal dari cluster sumber.']);
        }
        sort($selected);

        return $selected;
    }

    /**
     * @param  list<int>  $affected
     * @return array{0: \Illuminate\Database\Eloquent\Collection<int, IncidentAssignment>, 1: array<string, mixed>}
     */
    private function lockAndSnapshotAffected(array $affected, IncidentCluster $source, ?IncidentCluster $target): array
    {
        Incident::query()->whereKey($affected)->orderBy('id')->lockForUpdate()->get(['id']);
        $assignments = IncidentAssignment::query()
            ->with(['incident:id,code', 'ranger' => fn ($query) => $query->withTrashed()->select('id', 'name')])
            ->whereIn('incident_id', $affected)->orderBy('id')->lockForUpdate()->get();

        $snapshot = [
            'source_lead_id' => $source->lead_ranger_id,
            'target_lead_id' => $target?->lead_ranger_id,
            'assignments' => $assignments->map->only(['id', 'incident_id', 'ranger_id'])->all(),
        ];

        return [$assignments, $snapshot];
    }

    /**
     * @param  list<int>  $selected
     * @param  array<string, mixed>  $snapshot
     * @param  \Illuminate\Database\Eloquent\Collection<int, IncidentAssignment>  $assignments
     * @param  array<string, mixed>  $data
     * @return array{preview?: array<string, mixed>, lead?: ?User}
     */
    private function handleConfirmation(IncidentClusterCorrectionContext $context): array
    {
        $token = $context->data['confirmation'] ?? null;
        $needsConfirmation = $this->checkIfConfirmationNeeded($context->assignments, $context->source, $context->target);

        if (! $needsConfirmation && $token === null) {
            return ['lead' => null];
        }

        $signature = $this->generateSignature($context);
        $rangers = $this->fetchAvailableRangers();

        if ($token === null) {
            return $this->buildPreviewResponse($context, $signature, $rangers);
        }

        $this->validateConfirmationToken($token, $signature);
        $lead = $this->resolveLeadRanger($context->leadCluster, $rangers, $context->data);

        return ['lead' => $lead];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, IncidentAssignment>  $assignments
     */
    private function checkIfConfirmationNeeded($assignments, IncidentCluster $source, ?IncidentCluster $target): bool
    {
        return $assignments->isNotEmpty() || $source->lead_ranger_id !== null || $target?->lead_ranger_id !== null;
    }

    /**
     * @param  list<int>  $selected
     * @param  array<string, mixed>  $snapshot
     */
    private function generateSignature(IncidentClusterCorrectionContext $context): string
    {
        return hash('sha256', json_encode([
            $context->actor->id,
            $context->revision,
            $context->operation,
            $context->source->id,
            $context->target?->id,
            $context->selected,
            $context->snapshot,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    private function fetchAvailableRangers()
    {
        return User::query()->where('is_active', true)->whereHas('role', fn ($query) => $query->where('name', Role::RANGER));
    }

    /**
     * @param  list<int>  $selected
     * @param  \Illuminate\Database\Eloquent\Collection<int, IncidentAssignment>  $assignments
     * @param  \Illuminate\Database\Eloquent\Builder<User>  $rangers
     * @return array{preview: array<string, mixed>}
     */
    private function buildPreviewResponse(IncidentClusterCorrectionContext $context, string $signature, $rangers): array
    {
        return ['preview' => [
            'token' => Crypt::encryptString($signature),
            'source' => $context->source,
            'target' => $context->target,
            'operation' => $context->operation,
            'revision' => $context->revision,
            'selected' => $context->operation === 'merge' ? [] : $context->selected,
            'assignments' => $context->assignments,
            'leadCluster' => $context->leadCluster,
            'rangers' => $context->leadCluster === null ? collect() : $rangers->orderBy('name')->get(['id', 'name']),
        ]];
    }

    private function validateConfirmationToken(?string $token, string $signature): void
    {
        try {
            $confirmed = Crypt::decryptString($token);
        } catch (DecryptException) {
            $confirmed = '';
        }

        if (! hash_equals($signature, $confirmed)) {
            throw ValidationException::withMessages(['confirmation' => 'Konfirmasi sudah usang. Tinjau kembali dampak tindakan.']);
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<User>  $rangers
     * @param  array<string, mixed>  $data
     */
    private function resolveLeadRanger(?IncidentCluster $leadCluster, $rangers, array $data): ?User
    {
        if ($leadCluster === null) {
            return null;
        }

        $lead = $rangers->lockForUpdate()->find($data['ranger_id'] ?? 0);

        if ($lead === null) {
            throw ValidationException::withMessages(['ranger_id' => 'Pilih Ranger aktif untuk menangani cluster.']);
        }

        return $lead;
    }

    /**
     * @param  list<int>  $selected
     * @param  list<int>  $affected
     * @param  array<string, mixed>  $snapshot
     * @return array{cluster: ?IncidentCluster}
     */
    private function commitCorrection(IncidentClusterCorrectionContext $context, ?User $lead): array
    {
        $context->source->incidents()->detach($context->selected);
        $context->target?->incidents()->attach($context->selected);
        Incident::query()->whereKey($context->affected)->update(['cluster_manually_managed' => true]);

        $this->clustering->refreshCluster($context->source);
        if ($context->target !== null) {
            $this->clustering->refreshCluster($context->target);
        }
        if ($lead !== null) {
            $context->leadCluster?->update(['lead_ranger_id' => $lead->id]);
        }

        DB::table('incident_cluster_corrections')->insert([
            'source_cluster_id' => $context->source->id,
            'target_cluster_id' => $context->target?->id,
            'admin_id' => $context->actor->id,
            'operation' => $context->operation,
            'incident_ids' => json_encode($context->selected, JSON_THROW_ON_ERROR),
            'assignment_snapshot' => json_encode($context->snapshot, JSON_THROW_ON_ERROR),
            'lead_ranger_id' => $lead?->id,
            'created_at' => now(),
        ]);

        $this->clustering->advanceRevision();

        return ['cluster' => $context->target ?? ($context->source->report_count > 0 ? $context->source : null)];
    }
}
