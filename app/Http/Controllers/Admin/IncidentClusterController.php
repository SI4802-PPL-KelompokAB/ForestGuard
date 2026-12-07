<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ClusterIncidentsJob;
use App\Models\IncidentCluster;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class IncidentClusterController extends Controller
{
    public function index(): View
    {
        $clusters = IncidentCluster::query()
            ->availableForReview()
            ->with(['incidents.incidentType', 'incidents.forestArea', 'incidents.caseStatus'])
            ->latest('processed_at')
            ->latest('id')
            ->paginate(10);

        $mapClusters = IncidentCluster::query()
            ->availableForReview()
            ->select(['id', 'centroid_latitude', 'centroid_longitude', 'radius_km'])
            ->withCount('incidents as report_count')
            ->with('incidents:id,code,latitude,longitude')
            ->latest('processed_at')
            ->latest('id')
            ->get();

        return view('admin.incident-clusters.index', compact('clusters', 'mapClusters'));
    }

    public function show(int $cluster): View
    {
        $cluster = IncidentCluster::query()
            ->availableForReview()
            ->with([
                'incidents' => fn ($query) => $query->orderBy('incidents.id'),
                'incidents.incidentType',
                'incidents.forestArea',
                'incidents.caseStatus',
                'incidents.assignments.ranger',
            ])
            ->findOrFail($cluster);

        $statusCounts = $cluster->incidents
            ->countBy(fn ($incident) => $incident->caseStatus?->name ?? 'Status belum tercatat')
            ->sortKeys();

        return view('admin.incident-clusters.show', compact('cluster', 'statusCounts'));
    }

    public function process(): RedirectResponse
    {
        ClusterIncidentsJob::dispatch();

        return to_route('admin.incident-clusters.index')
            ->with('status', 'Proses pengelompokan insiden dimasukkan ke antrean. Jalankan queue worker untuk memperbarui hasil.');
    }
}
