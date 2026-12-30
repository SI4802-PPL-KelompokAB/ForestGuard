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
        $now = CarbonImmutable::now(config('app.timezone'));

        $patrols = $this->fetchPatrols($rangerScope, $period, $now);
        $forestAreas = $this->fetchForestAreas($rangerScope, $patrols);
        $checkpoints = $this->resolveCheckpoints($rangerScope, $patrols);
        $patrolRoutes = $this->formatPatrolRoutes($patrols, $rangerScope);
        $incidents = $this->fetchAndFormatIncidents($request, $rangerScope, $period, $now);
        $heatmapPoints = array_map(
            fn (array $incident): array => [$incident['lat'], $incident['lng'], $incident['heatmap_intensity']],
            $incidents
        );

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
        $incidentTypeId = $request->integer('incident_type_id') ?: null;
        $caseStatusId = $request->integer('case_status_id') ?: null;
        $clusterId = $rangerScope === null ? ($request->integer('cluster_id') ?: null) : null;

        $incidentsQuery = Incident::query()
            ->with(['incidentType:id,name', 'caseStatus:id,name', 'riskLevel:id,name,sort_order', 'forestArea:id,name'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');

        if ($rangerScope !== null) {
            $incidentsQuery->where(function ($query) use ($rangerScope): void {
                $query->whereHas('assignments', fn ($assignmentQuery) => $assignmentQuery->where('ranger_id', $rangerScope->id))
                    ->orWhereHas('patrol', fn ($patrolQuery) => $patrolQuery->where('ranger_id', $rangerScope->id));
            });
        }

        if ($incidentTypeId !== null) {
            $incidentsQuery->where('incident_type_id', $incidentTypeId);
        }

        if ($caseStatusId !== null) {
            $incidentsQuery->where('case_status_id', $caseStatusId);
        }

        if ($clusterId !== null) {
            $incidentsQuery->whereHas('clusters', fn ($clusterQuery) => $clusterQuery->where('incident_clusters.id', $clusterId));
        }

        $this->applyPeriodFilter($incidentsQuery, 'occurred_at', $period, $now);

        $incidentsCollection = $incidentsQuery->latest('occurred_at')->limit(500)->get();

        $assignedIncidentLookup = $rangerScope !== null
            ? IncidentAssignment::query()
                ->where('ranger_id', $rangerScope->id)
                ->whereIn('incident_id', $incidentsCollection->pluck('id'))
                ->pluck('incident_id')
                ->flip()
            : collect();

        return $incidentsCollection->map(
            fn (Incident $incident): array => $this->formatIncident($incident, $rangerScope, $assignedIncidentLookup)
        )->values()->all();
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
            'forest_area_id' => $incident->forest_area_id,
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
                ->map(fn (Checkpoint $checkpoint): array => [
                    'id' => $checkpoint->id,
                    'code' => $checkpoint->code,
                    'name' => $checkpoint->name,
                    'forest_area_name' => $checkpoint->forestArea?->name ?? 'Kawasan Hutan',
                    'lat' => (float) $checkpoint->latitude,
                    'lng' => (float) $checkpoint->longitude,
                ])->values()->all();
        }

        return $patrols
            ->flatMap(fn (Patrol $patrol) => $patrol->patrolCheckpoints->map(fn ($pc) => [
                'checkpoint' => $pc->checkpoint,
                'forest_area_name' => $patrol->forestArea?->name ?? 'Kawasan Hutan',
            ]))
            ->filter(fn (array $item): bool => $item['checkpoint'] !== null)
            ->unique(fn (array $item): int => $item['checkpoint']->id)
            ->map(fn (array $item): array => [
                'id' => $item['checkpoint']->id,
                'code' => $item['checkpoint']->code,
                'name' => $item['checkpoint']->name,
                'forest_area_name' => $item['forest_area_name'],
                'lat' => (float) $item['checkpoint']->latitude,
                'lng' => (float) $item['checkpoint']->longitude,
            ])->values()->all();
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
