<?php

namespace App\Services;

use App\Enums\PatrolStatus;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\Patrol;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class GisMapDataService
{
    /**
     * Bangun muatan data spasial (kawasan, rute patroli, checkpoint, insiden, dan titik heatmap)
     * untuk Peta GIS Admin atau Peta Tugas Ranger.
     *
     * @return array{
     *     forest_areas: list<array<string, mixed>>,
     *     checkpoints: list<array<string, mixed>>,
     *     patrol_routes: list<array<string, mixed>>,
     *     incidents: list<array<string, mixed>>,
     *     heatmap_points: list<array{0: float, 1: float, 2: float}>,
     *     summary: array{areas_count: int, routes_count: int, checkpoints_count: int, incidents_count: int}
     * }
     */
    public function build(Request $request, ?User $rangerScope = null): array
    {
        $period = $this->resolvePeriod($request->string('period')->trim()->toString());
        $now = CarbonImmutable::now(config('app.timezone));

        $patrols = $this->fetchPatrols($rangerScope, $period, $now);
        $forestAreas = $this->fetchForestAreas($rangerScope, $patrols);
        $checkpoints = $this->resolveCheckpoints($rangerScope, $patrols);
        $patrolRoutes = $this->formatPatrolRoutes($patrols, $rangerScope);
        $incidents = $this->fetchAndFormatIncidents($request, $rangerScope, $period, $now);
        $heatmapPoints = $this->extractHeatmapPoints($incidents);

        return $this->buildResponse($forestAreas, $checkpoints, $patrolRoutes, $incidents, $heatmapPoints);
    }

    /**
     * Extract heatmap points from incidents array.
     * 
     * @param  list<array<string, mixed>>  $incidents
     * @return list<array{0: float, 1: float, 2: float}>
     */
    private function extractHeatmapPoints(array $incidents): array
    {
        return array_map(function (array $incident): array {
            return [
                $incident['lat'],
                $incident['lng'],
                $incident['heatmap_intensity'],
            ];
        }, $incidents);
    }

    /**
     * @param  list<array<string, mixed>>  $forestAreas
     * @param  list<array<string, mixed>>  $checkpoints
     * @param  list<array<string, mixed>>  $patrolRoutes
     * @param  list<array<string, mixed>>  $incidents
     * @param  list<array{0: float, 1: float, 2: float}>  $heatmapPoints
     * @return array{
     *     forest_areas: list<array<string, mixed>>,
     *     checkpoints: list<array<string, mixed>>,
     *     patrol_routes: list<array<string, mixed>>,
     *     incidents: list<array<string, mixed>>,
     *     heatmap_points: list<array{0: float, 1: float, 2: float}>,
     *     summary: array{areas_count: int, routes_count: int, checkpoints_count: int, incidents_count: int}
     * }
     */
    private function buildResponse(
        array $forestAreas,
        array $checkpoints,
        array $patrolRoutes,
        array $incidents,
        array $heatmapPoints
    ): array {
        return [
            'forest_areas' => $forestAreas,
            'checkpoints' => $checkpoints,
            'patrol_routes' => $patrolRoutes,
            'incidents' => $incidents,
            'heatmap_points' => $heatmapPoints,
            'summary' => [
                'areas_count' => count($forestAreas),
                'routes_count' => count($patrolRoutes),
                'checkpoints_count' => count($checkpoints),
                'incidents_count' => count($incidents),
            ],
        ];
    }

    /**
     * @return Collection<int, Patrol>
     */
    private function fetchPatrols(?User $rangerScope, string $period, CarbonImmutable $now): Collection
    {
        $query = Patrol::query()
            ->with([
                'ranger:id,name',
                'forestArea:id,name',
                'tracks' => fn ($query) => $query->orderBy('recorded_at')->orderBy('id'),
                'patrolCheckpoints.checkpoint:id,forest_area_id,code,name,latitude,longitude',
            ]);

        if ($rangerScope !== null) {
            $query->where('ranger_id', $rangerScope->id);
        }

        $this->applyPeriodFilter($query, 'scheduled_at', $period, $now);

        return $query->orderByDesc('id')->get();
    }

    /**
     * @param  Collection<int, Patrol>  $patrols
     * @return list<array<string, mixed>>
     */
    private function fetchForestAreas(?User $rangerScope, Collection $patrols): array
    {
        $areasQuery = ForestArea::query()->orderBy('name');

        if ($rangerScope !== null) {
            $rangerAreaIds = $patrols->pluck('forest_area_id')->filter()->unique()->values();
            if ($rangerAreaIds->isNotEmpty()) {
                $areasQuery->whereIn('id', $rangerAreaIds);
            }
        }

        return $areasQuery->get()->map(fn (ForestArea $area): array => [
            'id' => $area->id,
            'name' => $area->name,
            'area_ha' => (float) $area->area_ha,
            'center_lat' => (float) $area->center_lat,
            'center_lng' => (float) $area->center_lng,
            'boundary' => $area->boundary,
        ])->values()->all();
    }

    /**
     * @param  Collection<int, Patrol>  $patrols
     * @return list<array<string, mixed>>
     */
    private function formatPatrolRoutes(Collection $patrols, ?User $rangerScope): array
    {
        return $patrols
            ->filter(fn (Patrol $patrol): bool => $patrol->tracks->isNotEmpty())
            ->map(fn (Patrol $patrol): array => [
                'id' => $patrol->id,
                'code' => $patrol->code,
                'status' => $patrol->status->value,
                'is_completed' => $patrol->status === PatrolStatus::Completed,
                'ranger_name' => $patrol->ranger?->name ?? 'Ranger',
                'forest_area_name' => $patrol->forestArea?->name ?? 'Kawasan Hutan',
                'distance_label' => $patrol->total_distance_km === null ? '0,0 km' : $patrol->formattedDistanceKm(),
                'detail_url' => $rangerScope !== null
                    ? route('ranger.patrols.show', $patrol)
                    : route('admin.patrols.show', $patrol),
                'points' => $patrol->tracks->map(fn ($track): array => [
                    (float) $track->latitude,
                    (float) $track->longitude,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchAndFormatIncidents(Request $request, ?User $rangerScope, string $period, CarbonImmutable $now): array
    {
        $incidentsQuery = $this->buildIncidentMapQuery($request, $rangerScope, $period, $now);
        $incidentsCollection = $incidentsQuery->latest('occurred_at')->limit(500)->get();

        $assignedIncidentLookup = $this->buildAssignedIncidentLookup($rangerScope, $incidentsCollection);

        return $incidentsCollection->map(
            fn (Incident $incident): array => $this->formatIncident($incident, $rangerScope, $assignedIncidentLookup)
        )->values()->all();
    }

    /**
     * @param  Collection<int, Incident>  $incidentsCollection
     * @return Collection<int, int>
     */
    private function buildAssignedIncidentLookup(?User $rangerScope, Collection $incidentsCollection): Collection
    {
        if ($rangerScope === null) {
            return collect();
        }

        return IncidentAssignment::query()
            ->where('ranger_id', $rangerScope->id)
            ->whereIn('incident_id', $incidentsCollection->pluck('id'))
            ->pluck('incident_id')
            ->flip();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Incident>
     */
    private function buildIncidentMapQuery(Request $request, ?User $rangerScope, string $period, CarbonImmutable $now): \Illuminate\Database\Eloquent\Builder
    {
        $query = Incident::query()
            ->with(['incidentType:id,name', 'caseStatus:id,name', 'riskLevel:id,name,sort_order', 'forestArea:id,name'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');

        $this->applyRangerScopeFilter($query, $rangerScope);
        $this->applyIncidentTypeFilter($query, $request);
        $this->applyCaseStatusFilter($query, $request);
        $this->applyClusterFilter($query, $request, $rangerScope);
        $this->applyPeriodFilter($query, 'occurred_at', $period, $now);

        return $query;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Incident>  $query
     */
    private function applyRangerScopeFilter(Builder $query, ?User $rangerScope): void
    {
        if ($rangerScope === null) {
            return;
        }

        $query->where(function ($subQuery) use ($rangerScope): void {
            $subQuery->whereHas('assignments', fn ($a) => $a->where('ranger_id', $rangerScope->id))
                ->orWhereHas('patrol', fn ($p) => $p->where('ranger_id', $rangerScope->id));
        });
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Incident>  $query
     */
    private function applyIncidentTypeFilter(Builder $query, Request $request): void
    {
        $incidentTypeId = $request->integer('incident_type_id') ?: null;

        if ($incidentTypeId !== null) {
            $query->where('incident_type_id', $incidentTypeId);
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Incident>  $query
     */
    private function applyCaseStatusFilter(Builder $query, Request $request): void
    {
        $caseStatusId = $request->integer('case_status_id') ?: null;

        if ($caseStatusId !== null) {
            $query->where('case_status_id', $caseStatusId);
        }
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Incident>  $query
     */
    private function applyClusterFilter(Builder $query, Request $request, ?User $rangerScope): void
    {
        if ($rangerScope !== null) {
            return;
        }

        $clusterId = $request->integer('cluster_id') ?: null;

        if ($clusterId !== null) {
            $query->whereHas('clusters', fn ($c) => $c->where('incident_clusters.id', $clusterId));
        }
    }

    /**
     * @param  Collection<int, int>  $assignedIncidentLookup
     * @return array<string, mixed>
     */
    private function formatIncident(Incident $incident, ?User $rangerScope, Collection $assignedIncidentLookup): array
    {
        $weight = max(1, (int) ($incident->riskLevel?->sort_order ?? 1));
        $detailUrl = $rangerScope !== null
            ? ($assignedIncidentLookup->has($incident->id)
                ? route('ranger.cases.show', $incident)
                : route('ranger.incidents.show', $incident))
            : route('admin.incidents.show', $incident);

        return [
            'id' => $incident->id,
            'code' => $incident->code,
            'description' => $incident->description,
            'lat' => (float) $incident->latitude,
            'lng' => (float) $incident->longitude,
            'type_id' => $incident->incident_type_id,
            'type_name' => $incident->incidentType?->name ?? 'Lainnya',
            'status_id' => $incident->case_status_id,
            'status_name' => $incident->caseStatus?->name ?? 'Reported',
            'risk_name' => $incident->riskLevel?->name ?? 'Belum dinilai',
            'risk_weight' => $weight,
            'heatmap_intensity' => min(1.0, round($weight / 4, 2)),
            'forest_area_name' => $incident->forestArea?->name ?? 'Jawa Barat',
            'occurred_at' => $incident->occurred_at?->timezone(config('app.timezone'))->format('d M Y, H:i') ?? '—',
            'detail_url' => $detailUrl,
        ];
    }

    private function applyPeriodFilter(Builder $query, string $column, string $period, CarbonImmutable $now): void
    {
        if ($period === 'month') {
            $query->whereBetween($column, [$now->startOfMonth()->utc(), $now->endOfMonth()->utc()]);
        } elseif ($period === 'year') {
            $query->whereBetween($column, [$now->startOfYear()->utc(), $now->endOfYear()->utc()]);
        }
    }

    /**
     * @param  Collection<int, Patrol>  $patrols
     * @return list<array<string, mixed>>
     */
    private function resolveCheckpoints(?User $rangerScope, $patrols): array
    {
        if ($rangerScope === null) {
            return Checkpoint::query()
                ->with('forestArea:id,name')
                ->whereHas('forestArea')
                ->orderBy('code')
                ->get()
                ->map(fn (Checkpoint $checkpoint): array => $this->formatCheckpointItem(
                    $checkpoint,
                    $checkpoint->forestArea?->name ?? 'Kawasan Hutan'
                ))->values()->all();
        }

        return $patrols
            ->flatMap(fn (Patrol $patrol) => $patrol->patrolCheckpoints->map(fn ($pc) => [
                'checkpoint' => $pc->checkpoint,
                'forest_area_name' => $patrol->forestArea?->name ?? 'Kawasan Hutan',
            ]))
            ->filter(fn (array $item): bool => $item['checkpoint'] !== null)
            ->unique(fn (array $item): int => $item['checkpoint']->id)
            ->map(fn (array $item): array => $this->formatCheckpointItem($item['checkpoint'], $item['forest_area_name']))
            ->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCheckpointItem(Checkpoint $checkpoint, string $forestAreaName): array
    {
        return [
            'id' => $checkpoint->id,
            'code' => $checkpoint->code,
            'name' => $checkpoint->name,
            'forest_area_name' => $forestAreaName,
            'lat' => (float) $checkpoint->latitude,
            'lng' => (float) $checkpoint->longitude,
        ];
    }

    private function resolvePeriod(string $period): string
    {
        return match (strtolower($period)) {
            'month', 'bulan' => 'month',
            'year', 'tahun' => 'year',
            default => 'all',
        };
    }
}
