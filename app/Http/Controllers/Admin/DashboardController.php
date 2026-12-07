<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\IncidentCluster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $year = $request->integer('year', now()->year);
        $month = $request->integer('month', now()->month);

        // Pastikan tahun dan bulan valid
        $year = max(2020, min((int) now()->year + 1, $year));
        $month = max(1, min(12, $month));

        // Metrik insiden untuk periode terpilih
        $baseQuery = fn () => Incident::query()
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month);

        $totalInsiden = $baseQuery()->count();
        $insidenDiproses = $baseQuery()->whereHas('caseStatus', fn ($q) => $q->where('name', '!=', 'Reported'))->count();
        $insidenSelesai = $baseQuery()->whereHas('caseStatus', fn ($q) => $q->where('name', 'Resolved'))->count();
        $insidenDitolak = $baseQuery()->whereHas('caseStatus', fn ($q) => $q->where('name', 'Rejected'))->count();

        // Distribusi per jenis insiden
        $perJenis = $baseQuery()
            ->join('incident_types', 'incidents.incident_type_id', '=', 'incident_types.id')
            ->select('incident_types.name as label', DB::raw('count(*) as total'))
            ->groupBy('incident_types.name')
            ->orderByDesc('total')
            ->get();

        // Daftar insiden untuk peta (dengan koordinat) — maks 500 titik
        $poinPeta = $baseQuery()
            ->select('id', 'code', 'latitude', 'longitude', 'incident_type_id')
            ->with('incidentType:id,name')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->limit(500)
            ->get();

        // Siapkan JSON peta agar Blade tidak salah parse arrow function
        $poinPetaJson = $poinPeta->map(fn ($p) => [
            'id' => $p->id,
            'code' => $p->code,
            'lat' => (float) $p->latitude,
            'lng' => (float) $p->longitude,
            'type' => $p->incidentType?->name ?? 'Tidak diketahui',
        ])->values();

        // Cluster filter — hanya jika tabel sudah ada di DB
        $clustersAda = Schema::hasTable('incident_clusters');
        $clusters = $clustersAda ? IncidentCluster::query()->availableForReview()->orderByDesc('report_count')->get() : collect();
        $clusterId = $request->integer('cluster_id') ?: null;
        $clusterDipilih = ($clustersAda && $clusterId)
            ? IncidentCluster::query()->availableForReview()->with('incidents:id,latitude,longitude,code,incident_type_id')->find($clusterId)
            : null;

        // Daftar tahun tersedia (sejak 2024)
        $tahunTersedia = range((int) now()->year, 2024, -1);

        return view('admin.dashboard', compact(
            'year', 'month',
            'totalInsiden', 'insidenDiproses', 'insidenSelesai', 'insidenDitolak',
            'perJenis', 'poinPetaJson',
            'clusters', 'clusterId', 'clusterDipilih', 'clustersAda',
            'tahunTersedia',
        ));
    }
}
