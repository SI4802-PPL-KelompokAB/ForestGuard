<?php

namespace App\Http\Controllers\Ranger;

use App\Http\Controllers\Controller;
use App\Models\CaseStatus;
use App\Models\IncidentType;
use App\Services\GisMapDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GisMapController extends Controller
{
    public function index(Request $request, GisMapDataService $gisService): View
    {
        return view('ranger.gis.index', [
            'initialData' => $gisService->build($request, $request->user()),
            'incidentTypes' => IncidentType::query()->orderBy('name')->get(),
            'caseStatuses' => CaseStatus::query()->orderBy('sequence')->get(),
            'clusters' => collect(),
            'selectedTypeId' => $request->integer('incident_type_id') ?: null,
            'selectedStatusId' => $request->integer('case_status_id') ?: null,
            'selectedClusterId' => null,
            'selectedPeriod' => $request->string('period')->trim()->toString() ?: 'all',
        ]);
    }

    public function data(Request $request, GisMapDataService $gisService): JsonResponse
    {
        return response()
            ->json($gisService->build($request, $request->user()))
            ->header('Cache-Control', 'no-store');
    }
}
