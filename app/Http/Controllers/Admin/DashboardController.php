<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PatrolStatus;
use App\Http\Controllers\Controller;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentCluster;
use App\Models\IncidentType;
use App\Models\Patrol;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const ACTIVE_CASE_STATUSES = [
        'Verified',
        'Assigned',
        'Investigation/Response',
        'Monitoring',
    ];

    public function __invoke(Request $request): View
    {
        $year = $request->integer('year', now()->year);
        $month = $request->integer('month', now()->month);

        // Pastikan tahun dan bulan valid
        $year = max(2020, min((int) now()->year + 1, $year));
        $month = max(1, min(12, $month));

        // Metrik insiden untuk periode terpilih (PBI-29)
        $baseQuery = fn () => Incident::query()
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month);

        $totalInsiden = $baseQuery()->count();
        $insidenDiproses = $baseQuery()->whereHas('caseStatus', fn ($q) => $q->where('name', '!=', 'Reported'))->count();
        $insidenSelesai = $baseQuery()->whereHas('caseStatus', fn ($q) => $q->where('name', 'Resolved'))->count();
        $insidenDitolak = $baseQuery()->whereHas('caseStatus', fn ($q) => $q->where('name', 'Rejected'))->count();

        // 5 KPI Utama Keseluruhan (PBI-23)
        $patroliSelesai = Patrol::query()->where('status', PatrolStatus::Completed->value)->count();
        $insidenTercatat = Incident::query()->count();
        $kasusAktif = Incident::query()
            ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', self::ACTIVE_CASE_STATUSES))
            ->count();
        $kasusSelesai = Incident::query()
            ->whereHas('caseStatus', fn ($q) => $q->where('name', 'Resolved'))
            ->count();
        $menungguVerifikasi = Incident::query()
            ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', Incident::PENDING_VERIFICATION_STATUSES))
            ->count();

        // Distribusi per jenis insiden (periode terpilih untuk PBI-29, plus keseluruhan untuk grafik PBI-23)
        $perJenis = $baseQuery()
            ->join('incident_types', 'incidents.incident_type_id', '=', 'incident_types.id')
            ->select('incident_types.name as label', DB::raw('count(*) as total'))
            ->groupBy('incident_types.name')
            ->orderByDesc('total')
            ->get();

        $kategoriKeseluruhan = IncidentType::query()
            ->withCount('incidents')
            ->orderByDesc('incidents_count')
            ->orderBy('name')
            ->get()
            ->map(fn (IncidentType $type): array => [
                'label' => $type->name,
                'total' => (int) $type->incidents_count,
            ])
            ->values();

        // Tren laporan masuk 7 hari terakhir (PBI-23)
        $tz = config('app.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $start7Days = $today->subDays(6);

        $recentIncidents = Incident::query()
            ->where('created_at', '>=', $start7Days->utc())
            ->get(['id', 'created_at']);

        $countsByDate = $recentIncidents
            ->groupBy(fn (Incident $incident): string => $incident->created_at->timezone($tz)->format('Y-m-d'))
            ->map->count();

        $laporan7Hari = collect(range(0, 6))->map(function (int $offset) use ($start7Days, $countsByDate): array {
            $day = $start7Days->addDays($offset);
            $key = $day->format('Y-m-d');

            return [
                'date' => $key,
                'label' => $day->locale('id')->isoFormat('ddd'),
                'full_label' => $day->locale('id')->isoFormat('D MMM'),
                'total' => (int) ($countsByDate->get($key, 0)),
            ];
        })->values();

        // Area berisiko tinggi berdasarkan skor risiko kasus aktif (PBI-23)
        $activeIncidents = Incident::query()
            ->with(['forestArea:id,name', 'riskLevel:id,name,sort_order'])
            ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', self::ACTIVE_CASE_STATUSES))
            ->whereNotNull('forest_area_id')
            ->get(['id', 'forest_area_id', 'risk_level_id']);

        $areaBerisikoTinggi = $activeIncidents
            ->groupBy('forest_area_id')
            ->map(function ($group, $forestAreaId): ?array {
                $area = $group->first()?->forestArea ?? ForestArea::query()->find($forestAreaId);
                if (! $area) {
                    return null;
                }

                $score = $group->sum(fn (Incident $inc): int => max(1, (int) ($inc->riskLevel?->sort_order ?? 1)));

                return [
                    'forest_area_id' => $area->id,
                    'name' => $area->name,
                    'active_count' => $group->count(),
                    'risk_score' => $score,
                ];
            })
            ->filter()
            ->sortByDesc('risk_score')
            ->values()
            ->take(5);

        $prioritasPatroliArea = $areaBerisikoTinggi->first()['name'] ?? null;

        // Antrean laporan "Perlu tindakan" (PBI-23)
        $perluTindakan = Incident::query()
            ->with(['incidentType:id,name', 'forestArea:id,name', 'caseStatus:id,name'])
            ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', Incident::PENDING_VERIFICATION_STATUSES))
            ->latest('created_at')
            ->limit(6)
            ->get();

        // Daftar insiden untuk peta (dengan koordinat) — maks 500 titik (PBI-29)
        $poinPeta = $baseQuery()
            ->select('id', 'code', 'latitude', 'longitude', 'incident_type_id')
            ->with('incidentType:id,name')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->limit(500)
            ->get();

        $poinPetaJson = $poinPeta->map(fn ($p) => [
            'id' => $p->id,
            'code' => $p->code,
            'lat' => (float) $p->latitude,
            'lng' => (float) $p->longitude,
            'type' => $p->incidentType?->name ?? 'Tidak diketahui',
        ])->values();

        // Cluster filter — hanya jika tabel sudah ada di DB
        $clustersAda = Schema::hasTable('incident_clusters');
        $clusters = $clustersAda
            ? IncidentCluster::query()
                ->where('status', 'processed')
                ->where('report_count', '>', 0)
                ->orderByDesc('report_count')
                ->get()
            : collect();
        $clusterId = $request->integer('cluster_id') ?: null;
        $clusterDipilih = ($clustersAda && $clusterId)
            ? IncidentCluster::with('incidents:id,latitude,longitude,code,incident_type_id')->find($clusterId)
            : null;

        // Daftar tahun tersedia (sejak 2024)
        $tahunTersedia = range((int) now()->year, 2024, -1);

        return view('admin.dashboard', compact(
            'year', 'month',
            'totalInsiden', 'insidenDiproses', 'insidenSelesai', 'insidenDitolak',
            'patroliSelesai', 'insidenTercatat', 'kasusAktif', 'kasusSelesai', 'menungguVerifikasi',
            'perJenis', 'kategoriKeseluruhan', 'laporan7Hari',
            'areaBerisikoTinggi', 'prioritasPatroliArea', 'perluTindakan',
            'poinPetaJson',
            'clusters', 'clusterId', 'clusterDipilih', 'clustersAda',
            'tahunTersedia',
        ));
    }
}
