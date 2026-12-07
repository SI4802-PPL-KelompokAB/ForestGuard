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
            if ($revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Data cluster sudah berubah. Tinjau ulang sebelum menyimpan.']);
            }

            $operation = $data['operation'];
            $source = IncidentCluster::query()->availableForReview()->with('leadRanger')->find($sourceId);
            if ($source === null) {
                throw ValidationException::withMessages(['revision' => 'Cluster sumber sudah tidak aktif. Buka daftar cluster terbaru.']);
            }

            $target = null;
            if ($operation !== 'split') {
                $target = IncidentCluster::query()->availableForReview()->with('leadRanger')->whereKeyNot($sourceId)->find($data['target_cluster_id']);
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
            }

            $sourceMembers = $source->incidents()->allRelatedIds()->all();
            $selected = $operation === 'merge' ? $sourceMembers : array_map('intval', $data['incident_ids']);
            if (array_diff($selected, $sourceMembers) !== []) {
                throw ValidationException::withMessages(['incident_ids' => 'Semua laporan yang dipilih harus berasal dari cluster sumber.']);
            }
            sort($selected);

            $affected = array_merge($sourceMembers, $target?->incidents()->allRelatedIds()->all() ?? []);
            Incident::query()->whereKey($affected)->orderBy('id')->lockForUpdate()->get(['id']);
            $assignments = IncidentAssignment::query()
                ->with(['incident:id,code', 'ranger' => fn ($query) => $query->withTrashed()->select('id', 'name')])
                ->whereIn('incident_id', $affected)->orderBy('id')->lockForUpdate()->get();
            $snapshot = [
                'source_lead_id' => $source->lead_ranger_id,
                'target_lead_id' => $target?->lead_ranger_id,
                'assignments' => $assignments->map->only(['id', 'incident_id', 'ranger_id'])->all(),
            ];
            $token = $data['confirmation'] ?? null;
            $needsConfirmation = $assignments->isNotEmpty() || $source->lead_ranger_id !== null || $target?->lead_ranger_id !== null;
            $leadCluster = $target ?? (count($selected) < count($sourceMembers) ? $source : null);
            $lead = null;

            if ($needsConfirmation || $token !== null) {
                $signature = hash('sha256', json_encode([
                    $actor->id, $revision, $operation, $source->id, $target?->id, $selected, $snapshot,
                ], JSON_THROW_ON_ERROR));
                $rangers = User::query()->where('is_active', true)->whereHas('role', fn ($query) => $query->where('name', Role::RANGER));
                if ($token === null) {
                    return ['preview' => [
                        'token' => Crypt::encryptString($signature),
                        'source' => $source,
                        'target' => $target,
                        'operation' => $operation,
                        'revision' => $revision,
                        'selected' => $operation === 'merge' ? [] : $selected,
                        'assignments' => $assignments,
                        'leadCluster' => $leadCluster,
                        'rangers' => $leadCluster === null ? collect() : $rangers->orderBy('name')->get(['id', 'name']),
                    ]];
                }

                try {
                    $confirmed = Crypt::decryptString($token);
                } catch (DecryptException) {
                    $confirmed = '';
                }
                if (! hash_equals($signature, $confirmed)) {
                    throw ValidationException::withMessages(['confirmation' => 'Konfirmasi sudah usang. Tinjau kembali dampak tindakan.']);
                }

                if ($leadCluster !== null) {
                    $lead = $rangers->lockForUpdate()->find($data['ranger_id'] ?? 0);
                    if ($lead === null) {
                        throw ValidationException::withMessages(['ranger_id' => 'Pilih Ranger aktif untuk menangani cluster.']);
                    }
                }
            }

            $source->incidents()->detach($selected);
            $target?->incidents()->attach($selected);
            Incident::query()->whereKey($affected)->update(['cluster_manually_managed' => true]);

            $this->clustering->refreshCluster($source);
            if ($target !== null) {
                $this->clustering->refreshCluster($target);
            }
            if ($lead !== null) {
                $leadCluster->update(['lead_ranger_id' => $lead->id]);
            }

            DB::table('incident_cluster_corrections')->insert([
                'source_cluster_id' => $source->id,
                'target_cluster_id' => $target?->id,
                'admin_id' => $actor->id,
                'operation' => $operation,
                'incident_ids' => json_encode($selected, JSON_THROW_ON_ERROR),
                'assignment_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'lead_ranger_id' => $lead?->id,
                'created_at' => now(),
            ]);

            $this->clustering->advanceRevision();

            return ['cluster' => $target ?? ($source->report_count > 0 ? $source : null)];
        });
    }
}
