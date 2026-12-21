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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

// ## [PBI-29] Controller utama untuk halaman Dasbor Admin (/admin/dashboard)
class DashboardController extends Controller
{
    private const ACTIVE_CASE_STATUSES = [
        'Verified',
        'Assigned',
        'Investigation/Response',
        'Monitoring',
    ];

    // ## Ambil pilihan tahun & bulan dari URL, lalu kumpulkan semua data metrik, peta, dan cluster untuk ditampilkan
    public function __invoke(Request $request): View
    {
        [$year, $month] = $this->resolvePeriod($request);

        return view('admin.dashboard', $this->buildDashboardData($request, $year, $month));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDashboardData(Request $request, int $year, int $month): array
    {
        return array_merge(
            $this->buildBasicPeriodData($year, $month),
            $this->buildPeriodMetrics($year, $month),
            $this->buildOverallKpis(),
            $this->buildCategoryMetrics($year, $month),
            $this->buildTrendAndQueueData($year, $month),
            $this->buildHighRiskAreas(),
            $this->buildClusterFilterData($request),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBasicPeriodData(int $year, int $month): array
    {
        return [
            'year' => $year,
            'month' => $month,
            'tahunTersedia' => range((int) now()->year, 2024, -1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTrendAndQueueData(int $year, int $month): array
    {
        return [
            'laporan7Hari' => $this->buildSevenDayTrend(),
            'perluTindakan' => $this->fetchPendingVerificationQueue(),
            'poinPetaJson' => $this->buildMapPoints($year, $month),
        ];
    }

    /**
     * Validasi dan batasi rentang tahun serta bulan dari request.
     *
     * @return array{0: int, 1: int}
     */
    // ## Baca filter tahun & bulan (default pakai tahun & bulan berjalan, tanpa opsi "Semua")
    private function resolvePeriod(Request $request): array
    {
        $year = max(2020, min((int) now()->year + 1, $request->integer('year', now()->year)));
        $month = max(1, min(12, $request->integer('month', now()->month)));

        return [$year, $month];
    }

    /**
     * Query dasar insiden untuk periode tahun dan bulan terpilih.
     *
     * @return Builder<Incident>
     */
    private function periodIncidentQuery(int $year, int $month): Builder
    {
        return Incident::query()
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month);
    }

    /**
     * Hitung metrik ringkasan insiden untuk periode terpilih (PBI-29).
     *
     * @return array<string, int>
     */
    // ## Hitung 4 kartu angka periode (Total Insiden, Diproses, Selesai, Ditolak)
    private function buildPeriodMetrics(int $year, int $month): array
    {
        return [
            'totalInsiden' => $this->periodIncidentQuery($year, $month)->count(),
            'insidenDiproses' => $this->periodIncidentQuery($year, $month)
                ->whereHas('caseStatus', fn ($q) => $q->where('name', '!=', 'Reported'))
                ->count(),
            'insidenSelesai' => $this->periodIncidentQuery($year, $month)
                ->whereHas('caseStatus', fn ($q) => $q->where('name', 'Resolved'))
                ->count(),
            'insidenDitolak' => $this->periodIncidentQuery($year, $month)
                ->whereHas('caseStatus', fn ($q) => $q->where('name', 'Rejected'))
                ->count(),
        ];
    }

    /**
     * Hitung 5 KPI utama keseluruhan sistem (PBI-23).
     *
     * @return array<string, int>
     */
    private function buildOverallKpis(): array
    {
        return [
            'patroliSelesai' => Patrol::query()->where('status', PatrolStatus::Completed->value)->count(),
            'insidenTercatat' => Incident::query()->count(),
            'kasusAktif' => Incident::query()
                ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', self::ACTIVE_CASE_STATUSES))
                ->count(),
            'kasusSelesai' => Incident::query()
                ->whereHas('caseStatus', fn ($q) => $q->where('name', 'Resolved'))
                ->count(),
            'menungguVerifikasi' => Incident::query()
                ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', Incident::PENDING_VERIFICATION_STATUSES))
                ->count(),
        ];
    }

    /**
     * Hitung distribusi insiden per jenis untuk periode terpilih dan keseluruhan.
     *
     * @return array<string, Collection<int, mixed>>
     */
    // ## Hitung jumlah insiden per jenis (Kebakaran, Illegal Logging, dll) untuk periode terpilih
    private function buildCategoryMetrics(int $year, int $month): array
    {
        $perJenis = $this->periodIncidentQuery($year, $month)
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

        return [
            'perJenis' => $perJenis,
            'kategoriKeseluruhan' => $kategoriKeseluruhan,
        ];
    }

    /**
     * Bangun data tren laporan masuk 7 hari terakhir (PBI-23).
     *
     * @return Collection<int, array<string, int|string>>
     */
    private function buildSevenDayTrend(): Collection
    {
        $tz = config('app.timezone');
        $start7Days = CarbonImmutable::now($tz)->startOfDay()->subDays(6);

        $countsByDate = Incident::query()
            ->where('created_at', '>=', $start7Days->utc())
            ->get(['id', 'created_at'])
            ->groupBy(fn (Incident $incident): string => $incident->created_at->timezone($tz)->format('Y-m-d'))
            ->map->count();

        return collect(range(0, 6))->map(function (int $offset) use ($start7Days, $countsByDate): array {
            $day = $start7Days->addDays($offset);
            $key = $day->format('Y-m-d');

            return [
                'date' => $key,
                'label' => $day->locale('id')->isoFormat('ddd'),
                'full_label' => $day->locale('id')->isoFormat('D MMM'),
                'total' => (int) ($countsByDate->get($key, 0)),
            ];
        })->values();
    }

    /**
     * Hitung 5 area berisiko tinggi berdasarkan skor risiko kasus aktif (PBI-23).
     *
     * @return array{areaBerisikoTinggi: Collection<int, array<string, int|string>>, prioritasPatroliArea: ?string}
     */
    private function buildHighRiskAreas(): array
    {
        $activeIncidents = $this->fetchActiveIncidentsForRiskCalculation();

        $areaBerisikoTinggi = $this->groupAndScoreByArea($activeIncidents);

        return [
            'areaBerisikoTinggi' => $areaBerisikoTinggi,
            'prioritasPatroliArea' => $areaBerisikoTinggi->first()['name'] ?? null,
        ];
    }

    /**
     * @return Collection<int, Incident>
     */
    private function fetchActiveIncidentsForRiskCalculation(): Collection
    {
        return Incident::query()
            ->with(['forestArea:id,name', 'riskLevel:id,name,sort_order'])
            ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', self::ACTIVE_CASE_STATUSES))
            ->whereNotNull('forest_area_id')
            ->get(['id', 'forest_area_id', 'risk_level_id']);
    }

    /**
     * @param  Collection<int, Incident>  $activeIncidents
     * @return Collection<int, array<string, int|string>>
     */
    private function groupAndScoreByArea(Collection $activeIncidents): Collection
    {
        return $activeIncidents
            ->groupBy('forest_area_id')
            ->map(fn (Collection $group, $forestAreaId): ?array => $this->calculateAreaRisk($group, $forestAreaId))
            ->filter()
            ->sortByDesc('risk_score')
            ->values()
            ->take(5);
    }

    /**
     * @param  Collection<int, Incident>  $group
     */
    private function calculateAreaRisk(Collection $group, int $forestAreaId): ?array
    {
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
    }

    /**
     * Ambil antrean laporan terbaru yang menunggu verifikasi Admin.
     *
     * @return Collection<int, Incident>
     */
    private function fetchPendingVerificationQueue(): Collection
    {
        return Incident::query()
            ->with(['incidentType:id,name', 'forestArea:id,name', 'caseStatus:id,name'])
            ->whereHas('caseStatus', fn ($q) => $q->whereIn('name', Incident::PENDING_VERIFICATION_STATUSES))
            ->latest('created_at')
            ->limit(6)
            ->get();
    }

    /**
     * Ambil titik koordinat insiden untuk visualisasi peta (maksimal 500 titik).
     *
     * @return Collection<int, array<string, float|int|string>>
     */
    // ## Ambil daftar titik koordinat insiden pada periode terpilih untuk digambar di peta Leaflet
    private function buildMapPoints(int $year, int $month): Collection
    {
        return $this->periodIncidentQuery($year, $month)
            ->select('id', 'code', 'latitude', 'longitude', 'incident_type_id')
            ->with('incidentType:id,name')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->limit(500)
            ->get()
            ->map(fn (Incident $p): array => [
                'id' => $p->id,
                'code' => $p->code,
                'lat' => (float) $p->latitude,
                'lng' => (float) $p->longitude,
                'type' => $p->incidentType?->name ?? 'Tidak diketahui',
            ])
            ->values();
    }

    /**
     * Muat data dropdown dan detail cluster terpilih jika tabel cluster tersedia.
     *
     * @return array{clusters: Collection<int, IncidentCluster>, clusterId: ?int, clusterDipilih: ?IncidentCluster, clustersAda: bool}
     */
    // ## Muat daftar cluster untuk dropdown dan detail cluster terpilih (sentroid, radius, jumlah laporan)
    private function buildClusterFilterData(Request $request): array
    {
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

        return [
            'clusters' => $clusters,
            'clusterId' => $clusterId,
            'clusterDipilih' => $clusterDipilih,
            'clustersAda' => $clustersAda,
        ];
    }
}
