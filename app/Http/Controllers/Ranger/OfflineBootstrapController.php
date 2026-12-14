<?php

namespace App\Http\Controllers\Ranger;

use App\Enums\PatrolStatus;
use App\Http\Controllers\Controller;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Patrol;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class OfflineBootstrapController extends Controller
{
    /**
     * Endpoint JSON baca-saja untuk menyimpan data referensi offline milik Ranger yang sedang login.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $patrols = $this->fetchPatrols($user);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => 'ranger',
            ],
            'patrols' => $patrols,
            'incident_types' => $this->fetchIncidentTypes(),
            'forest_areas' => $this->fetchForestAreas(),
            'assigned_cases' => $this->fetchAssignedCases($user),
            'precache_assets' => $this->resolvePrecacheAssets(),
            'precache_pages' => $this->resolvePrecachePages($patrols),
            'generated_at' => now('UTC')->toISOString(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Ambil daftar patroli aktif/ditugaskan milik Ranger dalam format offline-ready.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchPatrols(User $user): Collection
    {
        return $user->patrols()
            ->with([
                'forestArea:id,name,center_lat,center_lng,boundary',
                'patrolCheckpoints.checkpoint:id,code,name,latitude,longitude',
                'observations.evidences:id,client_uuid,observation_id,mime_type,file_size,captured_at',
            ])
            ->withCount('tracks')
            ->whereIn('status', [
                PatrolStatus::Assigned->value,
                PatrolStatus::InProgress->value,
            ])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [PatrolStatus::InProgress->value])
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Patrol $patrol): array => $this->formatPatrol($patrol))
            ->values();
    }

    /**
     * Format satu data patroli beserta checkpoint dan observasinya.
     *
     * @return array<string, mixed>
     */
    private function formatPatrol(Patrol $patrol): array
    {
        return [
            'id' => $patrol->id,
            'code' => $patrol->code,
            'client_uuid' => $patrol->client_uuid,
            'status' => $patrol->status->value,
            'forest_area_id' => $patrol->forest_area_id,
            'forest_area_name' => $patrol->forestArea?->name,
            'forest_area' => $patrol->forestArea ? [
                'id' => $patrol->forestArea->id,
                'name' => $patrol->forestArea->name,
                'center_lat' => $patrol->forestArea->center_lat !== null ? (float) $patrol->forestArea->center_lat : null,
                'center_lng' => $patrol->forestArea->center_lng !== null ? (float) $patrol->forestArea->center_lng : null,
                'boundary' => $patrol->forestArea->boundary,
            ] : null,
            'scheduled_at' => $patrol->scheduled_at?->toISOString(),
            'started_at' => $patrol->started_at?->toISOString(),
            'ended_at' => $patrol->ended_at?->toISOString(),
            'total_distance_km' => $patrol->total_distance_km !== null ? (float) $patrol->total_distance_km : null,
            'tracks_count' => $patrol->tracks_count ?? 0,
            'checkpoints' => $patrol->patrolCheckpoints->map(fn ($pc): array => [
                'id' => $pc->id,
                'client_uuid' => $pc->client_uuid,
                'checkpoint_id' => $pc->checkpoint_id,
                'sequence' => $pc->sequence,
                'code' => $pc->checkpoint?->code,
                'name' => $pc->checkpoint?->name,
                'latitude' => $pc->checkpoint?->latitude !== null ? (float) $pc->checkpoint->latitude : null,
                'longitude' => $pc->checkpoint?->longitude !== null ? (float) $pc->checkpoint->longitude : null,
                'visited_at' => $pc->visited_at?->toISOString(),
                'actual_latitude' => $pc->latitude !== null ? (float) $pc->latitude : null,
                'actual_longitude' => $pc->longitude !== null ? (float) $pc->longitude : null,
            ])->values()->all(),
            'observations' => $patrol->observations->map(fn ($obs): array => [
                'id' => $obs->id,
                'client_uuid' => $obs->client_uuid,
                'category' => $obs->category->value,
                'description' => $obs->description,
                'latitude' => (float) $obs->latitude,
                'longitude' => (float) $obs->longitude,
                'observed_at' => $obs->observed_at?->toISOString(),
                'location_recorded_at' => $obs->location_recorded_at?->toISOString(),
            ])->values()->all(),
        ];
    }

    /**
     * Ambil daftar jenis insiden untuk referensi form offline.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchIncidentTypes(): Collection
    {
        return IncidentType::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (IncidentType $type): array => [
                'id' => $type->id,
                'name' => $type->name,
            ])
            ->values();
    }

    /**
     * Ambil daftar kawasan hutan untuk referensi peta offline.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchForestAreas(): Collection
    {
        return ForestArea::query()
            ->orderBy('name')
            ->get(['id', 'name', 'center_lat', 'center_lng', 'boundary'])
            ->map(fn (ForestArea $area): array => [
                'id' => $area->id,
                'name' => $area->name,
                'center_lat' => $area->center_lat !== null ? (float) $area->center_lat : null,
                'center_lng' => $area->center_lng !== null ? (float) $area->center_lng : null,
                'boundary' => $area->boundary,
            ])
            ->values();
    }

    /**
     * Ambil daftar kasus insiden yang ditugaskan kepada Ranger.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchAssignedCases(User $user): Collection
    {
        return Incident::query()
            ->with([
                'incidentType:id,name',
                'forestArea:id,name',
                'caseStatus:id,name',
                'riskLevel:id,name',
            ])
            ->whereHas('assignments', fn ($query) => $query->where('ranger_id', $user->id))
            ->whereHas('caseStatus', fn ($query) => $query->where('name', '!=', 'Rejected'))
            ->latest('occurred_at')
            ->limit(50)
            ->get()
            ->map(fn (Incident $incident): array => [
                'id' => $incident->id,
                'code' => $incident->code,
                'client_uuid' => $incident->client_uuid,
                'description' => $incident->description,
                'incident_type' => $incident->incidentType?->name,
                'forest_area' => $incident->forestArea?->name,
                'case_status' => $incident->caseStatus?->name,
                'risk_level' => $incident->riskLevel?->name,
                'occurred_at' => $incident->occurred_at?->toISOString(),
                'latitude' => (float) $incident->latitude,
                'longitude' => (float) $incident->longitude,
            ])
            ->values();
    }

    /**
     * Kumpulkan daftar aset statis dan hasil build Vite untuk precache service worker.
     *
     * @return array<int, string>
     */
    private function resolvePrecacheAssets(): array
    {
        $precacheAssets = ['/offline', '/manifest.webmanifest', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/icon.svg'];
        $manifestPath = public_path('build/manifest.json');

        if (! is_file($manifestPath)) {
            return $precacheAssets;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (! is_array($manifest)) {
            return $precacheAssets;
        }

        foreach ($manifest as $entry) {
            foreach (['file', 'css', 'assets'] as $key) {
                $items = (array) ($entry[$key] ?? []);
                foreach ($items as $assetFile) {
                    if ($assetFile !== '') {
                        $precacheAssets[] = '/build/'.ltrim((string) $assetFile, '/');
                    }
                }
            }
        }

        return array_values(array_unique($precacheAssets));
    }

    /**
     * Kumpulkan daftar URL halaman yang perlu di-precache untuk mode offline.
     *
     * @param  Collection<int, array<string, mixed>>  $patrols
     * @return array<int, string>
     */
    private function resolvePrecachePages(Collection $patrols): array
    {
        $precachePages = [
            route('ranger.home', [], false),
            route('ranger.patrols.index', [], false),
            route('ranger.incidents.create', [], false),
            route('ranger.cases.index', [], false),
        ];

        foreach ($patrols as $patrolData) {
            $precachePages[] = route('ranger.patrols.show', $patrolData['id'], false);
        }

        return array_values(array_unique($precachePages));
    }
}
