<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CaseStatus;
use App\Models\IncidentCluster;
use App\Models\IncidentType;
use App\Services\GisMapDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class GisMapController extends Controller
{
    public function index(Request $request, GisMapDataService $gisService): View
    {
        $clusters = Schema::hasTable('incident_clusters')
            ? IncidentCluster::query()->orderByDesc('report_count')->get()
            : collect();

        return view('admin.gis.index', [
            'initialData' => $gisService->build($request),
            'incidentTypes' => IncidentType::query()->orderBy('name')->get(),
            'caseStatuses' => CaseStatus::query()->orderBy('sequence')->get(),
            'clusters' => $clusters,
            'selectedTypeId' => $request->integer('incident_type_id') ?: null,
            'selectedStatusId' => $request->integer('case_status_id') ?: null,
            'selectedClusterId' => $request->integer('cluster_id') ?: null,
            'selectedPeriod' => $request->string('period')->trim()->toString() ?: 'all',
        ]);
    }

    public function data(Request $request, GisMapDataService $gisService): JsonResponse
    {
        return response()
            ->json($gisService->build($request))
            ->header('Cache-Control', 'no-store');
    }
}
