<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CorrectIncidentClusterRequest;
use App\Jobs\ClusterIncidentsJob;
use App\Models\IncidentCluster;
use App\Services\IncidentClusterCorrectionService;
use App\Services\IncidentClusteringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    public function show(int $cluster, IncidentClusteringService $clustering): View
    {
        $revision = $clustering->revision();
        $cluster = IncidentCluster::query()
            ->availableForReview()
            ->with([
                'incidents' => fn ($query) => $query->orderBy('incidents.id'),
                'incidents.incidentType',
                'incidents.forestArea',
                'incidents.caseStatus',
                'incidents.assignments.ranger',
                'leadRanger',
            ])
            ->findOrFail($cluster);

        $statusCounts = $cluster->incidents
            ->countBy(fn ($incident) => $incident->caseStatus?->name ?? 'Status belum tercatat')
            ->sortKeys();

        $destinations = IncidentCluster::query()->availableForReview()
            ->whereKeyNot($cluster->id)->orderBy('id')->get(['id']);

        return view('admin.incident-clusters.show', compact('cluster', 'statusCounts', 'revision', 'destinations'));
    }

    public function correct(CorrectIncidentClusterRequest $request, int $cluster, IncidentClusterCorrectionService $correction): View|RedirectResponse
    {
        try {
            $result = $correction->apply($request->user(), $cluster, $request->validated());
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            $destination = IncidentCluster::query()->availableForReview()->whereKey($cluster)->exists()
                ? to_route('admin.incident-clusters.show', $cluster)
                : to_route('admin.incident-clusters.index');

            return $destination->withErrors($exception->errors())->withInput($request->except('confirmation', 'ranger_id'));
        }

        if (isset($result['preview'])) {
            return view('admin.incident-clusters.confirm-correction', $result['preview']);
        }

        $destination = $result['cluster'] === null
            ? to_route('admin.incident-clusters.index')
            : to_route('admin.incident-clusters.show', $result['cluster']);

        return $destination->with('status', 'Perubahan cluster berhasil disimpan.');
    }

    public function history(): View
    {
        $corrections = DB::table('incident_cluster_corrections as corrections')
            ->join('users as admin', 'admin.id', '=', 'corrections.admin_id')
            ->leftJoin('users as ranger', 'ranger.id', '=', 'corrections.lead_ranger_id')
            ->select('corrections.*', 'admin.name as admin_name', 'ranger.name as ranger_name')
            ->latest('corrections.id')
            ->paginate(20);

        return view('admin.incident-clusters.history', compact('corrections'));
    }

    public function process(): RedirectResponse
    {
        ClusterIncidentsJob::dispatch();

        return to_route('admin.incident-clusters.index')
            ->with('status', 'Proses pengelompokan insiden dimasukkan ke antrean. Jalankan queue worker untuk memperbarui hasil.');
    }
}
