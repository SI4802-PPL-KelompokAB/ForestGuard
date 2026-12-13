<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\IncidentCluster;
use App\Support\GeoLocationValidator;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IncidentClusteringService
{
    /**
     * Rebuild clusters for the selected incidents using centroid distance.
     *
     * @param  list<int>  $incidentIds
     * @return list<IncidentCluster>
     */
    public function cluster(array $incidentIds = [], ?float $radiusKm = null): array
    {
        $radiusKm = $this->resolveClusterRadius($radiusKm);

        return $this->withRevisionLock(function () use ($incidentIds, $radiusKm): array {
            $incidents = $this->fetchClusterableIncidents($incidentIds);

            if ($incidents->isEmpty()) {
                return [];
            }

            $this->removeExistingMemberships($incidents->modelKeys());

            $clusters = $this->buildAndStoreClusters($incidents, $radiusKm);

            $this->advanceRevision();

            return $clusters;
        });
    }

    private function resolveClusterRadius(?float $radiusKm): float
    {
        $radiusKm ??= (float) config('incident_clustering.radius_km', 5.0);

        if ($radiusKm <= 0) {
            throw new InvalidArgumentException('Radius clustering harus lebih besar dari 0 km.');
        }

        return $radiusKm;
    }

    /**
     * @param  list<int>  $incidentIds
     * @return Collection<int, Incident>
     */
    private function fetchClusterableIncidents(array $incidentIds): Collection
    {
        return Incident::query()
            ->when($incidentIds !== [], fn ($query) => $query->whereIn('id', $incidentIds))
            ->where('cluster_manually_managed', false)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (Incident $incident): bool => $this->hasValidCoordinates($incident))
            ->values();
    }

    /**
     * @param  Collection<int, Incident>  $incidents
     * @return list<IncidentCluster>
     */
    private function buildAndStoreClusters(Collection $incidents, float $radiusKm): array
    {
        $groups = $this->buildGroups($incidents, $radiusKm);
        $clusters = [];

        foreach ($groups as $group) {
            $clusters[] = $this->storeCluster($group, $radiusKm);
        }

        return $clusters;
    }

    public function revision(): int
    {
        return (int) DB::table('incident_cluster_state')->where('id', 1)->value('revision');
    }

    /**
     * Serialize automatic and manual regrouping before either reads membership.
     *
     * @template TResult
     *
     * @param  Closure(int): TResult  $operation
     * @return TResult
     */
    public function withRevisionLock(Closure $operation): mixed
    {
        return DB::transaction(function () use ($operation): mixed {
            DB::table('incident_cluster_state')->insertOrIgnore(['id' => 1]);
            DB::table('incident_cluster_state')->where('id', 1)->increment('revision', 0);

            return $operation($this->revision());
        }, attempts: 3);
    }

    public function advanceRevision(): void
    {
        DB::table('incident_cluster_state')->where('id', 1)->increment('revision');
    }

    public function refreshCluster(IncidentCluster $cluster): void
    {
        $members = $cluster->incidents()->get()->all();
        $centroid = $members === [] ? null : $this->centroid($members);

        $cluster->update([
            'centroid_latitude' => $centroid['latitude'] ?? null,
            'centroid_longitude' => $centroid['longitude'] ?? null,
            'report_count' => count($members),
            'status' => $members === [] ? 'inactive' : 'processed',
        ]);
    }

    public function distanceKm(float $latitudeFrom, float $longitudeFrom, float $latitudeTo, float $longitudeTo): float
    {
        return GeoLocationValidator::calculateDistance(
            $latitudeFrom,
            $longitudeFrom,
            $latitudeTo,
            $longitudeTo,
        );
    }

    /** @param list<int> $incidentIds */
    private function removeExistingMemberships(array $incidentIds): void
    {
        if ($incidentIds === []) {
            return;
        }

        $clusterIds = DB::table('incident_cluster_incident')
            ->whereIn('incident_id', $incidentIds)
            ->pluck('incident_cluster_id')
            ->all();

        DB::table('incident_cluster_incident')->whereIn('incident_id', $incidentIds)->delete();

        if ($clusterIds !== []) {
            IncidentCluster::query()
                ->whereIn('id', $clusterIds)
                ->whereDoesntHave('incidents')
                ->delete();
        }
    }

    /**
     * @param  Collection<int, Incident>  $incidents
     * @return list<list<Incident>>
     */
    private function buildGroups($incidents, float $radiusKm): array
    {
        $remaining = $incidents->all();
        $groups = [];

        while ($remaining !== []) {
            $group = $this->buildSingleGroup($remaining, $radiusKm);
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * Build a single group by expanding from a seed incident.
     *
     * @param  list<Incident>  $remaining  Remaining incidents, modified in place
     * @return list<Incident>
     */
    private function buildSingleGroup(array &$remaining, float $radiusKm): array
    {
        $seed = array_shift($remaining);
        $group = [$seed];
        $changed = true;

        while ($changed) {
            $changed = $this->expandGroup($group, $remaining, $radiusKm);
            $remaining = array_values($remaining);
        }

        return $group;
    }

    /**
     * Expand group by adding nearby candidates from remaining incidents.
     *
     * @param  list<Incident>  $group  Modified in place
     * @param  list<Incident>  $remaining  Modified in place
     */
    private function expandGroup(array &$group, array &$remaining, float $radiusKm): bool
    {
        $centroid = $this->centroid($group);
        $changed = false;

        foreach ($remaining as $index => $candidate) {
            if ($this->isWithinRadius($centroid, $candidate, $radiusKm)) {
                $group[] = $candidate;
                unset($remaining[$index]);
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * @param  array{latitude: float, longitude: float}  $centroid
     */
    private function isWithinRadius(array $centroid, Incident $candidate, float $radiusKm): bool
    {
        return $this->distanceKm(
            $centroid['latitude'],
            $centroid['longitude'],
            (float) $candidate->latitude,
            (float) $candidate->longitude,
        ) <= $radiusKm;
    }

    /** @param list<Incident> $group */
    private function storeCluster(array $group, float $radiusKm): IncidentCluster
    {
        $incidentIds = $this->extractSortedIncidentIds($group);
        $centroid = $this->centroid($group);
        $fingerprint = $this->generateFingerprint($incidentIds, $radiusKm);

        $cluster = $this->upsertCluster($fingerprint, $centroid, count($group), $radiusKm);
        $cluster->incidents()->sync($incidentIds);

        return $cluster->load('incidents');
    }

    /**
     * @param  list<Incident>  $group
     * @return list<int>
     */
    private function extractSortedIncidentIds(array $group): array
    {
        return collect($group)->pluck('id')->sort()->values()->all();
    }

    /**
     * @param  list<int>  $incidentIds
     */
    private function generateFingerprint(array $incidentIds, float $radiusKm): string
    {
        return hash('sha256', implode(',', $incidentIds).'|'.$radiusKm);
    }

    /**
     * @param  array{latitude: float, longitude: float}  $centroid
     */
    private function upsertCluster(string $fingerprint, array $centroid, int $reportCount, float $radiusKm): IncidentCluster
    {
        return IncidentCluster::query()->updateOrCreate(
            ['fingerprint' => $fingerprint],
            [
                'centroid_latitude' => $centroid['latitude'],
                'centroid_longitude' => $centroid['longitude'],
                'report_count' => $reportCount,
                'radius_km' => $radiusKm,
                'status' => 'processed',
                'processed_at' => now(),
            ],
        );
    }

    /** @param list<Incident> $group */
    private function centroid(array $group): array
    {
        $count = count($group);

        return [
            'latitude' => array_sum(array_map(fn (Incident $incident): float => (float) $incident->latitude, $group)) / $count,
            'longitude' => array_sum(array_map(fn (Incident $incident): float => (float) $incident->longitude, $group)) / $count,
        ];
    }

    private function hasValidCoordinates(Incident $incident): bool
    {
        return is_numeric($incident->latitude)
            && is_numeric($incident->longitude)
            && (float) $incident->latitude >= -90
            && (float) $incident->latitude <= 90
            && (float) $incident->longitude >= -180
            && (float) $incident->longitude <= 180;
    }
}
