<?php

namespace App\Http\Controllers\Ranger;

use App\Actions\Incidents\StoreIncidentReport;
use App\Actions\Incidents\TransitionIncidentStatus;
use App\Actions\Ranger\StartFieldVerification;
use App\Actions\Ranger\SubmitInvestigationUpdate;
use App\Enums\PatrolStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ranger\SubmitInvestigationUpdateRequest;
use App\Http\Requests\StoreIncidentRequest;
use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Observation;
use App\Models\Patrol;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IncidentController extends Controller
{
    public function index(Request $request): View
    {
        $incidents = Incident::query()
            ->with(['incidentType', 'forestArea', 'caseStatus', 'riskLevel'])
            ->whereHas('assignments', fn ($query) => $query->where('ranger_id', $request->user()->id))
            ->whereHas('caseStatus', fn ($query) => $query->where('name', '!=', 'Rejected'))
            ->latest('occurred_at')
            ->paginate(15);
        $statuses = CaseStatus::orderBy('sequence')->get();

        return view('ranger.incidents.index', compact('incidents', 'statuses'));
    }

    public function create(Request $request): View
    {
        $incidentTypes = IncidentType::orderBy('name')->get();
        $forestAreas = ForestArea::orderBy('name')->get();

        // Optional active patrol of current ranger
        $activePatrol = Patrol::where('ranger_id', $request->user()->id)
            ->where('status', PatrolStatus::InProgress)
            ->first();

        $sourceObservation = null;
        if ($request->filled('observation')) {
            $sourceObservation = Observation::with('patrol.forestArea')
                ->whereHas('patrol', fn ($query) => $query->where('ranger_id', $request->user()->id))
                ->findOrFail($request->integer('observation'));
        }

        return view('ranger.incidents.create', compact('incidentTypes', 'forestAreas', 'activePatrol', 'sourceObservation'));
    }

    public function store(StoreIncidentRequest $request, StoreIncidentReport $action): RedirectResponse
    {
        $validated = $request->validated();

        if (! empty($validated['patrol_id'])) {
            $request->user()->patrols()->findOrFail($validated['patrol_id']);
        }

        // Automatically assign active patrol if not provided and exists
        if (empty($validated['patrol_id'])) {
            $activePatrol = Patrol::where('ranger_id', $request->user()->id)
                ->where('status', PatrolStatus::InProgress)
                ->first();

            if ($activePatrol) {
                $validated['patrol_id'] = $activePatrol->id;
            }
        }

        $incident = $action->handle(
            $request->user(),
            $validated,
            $request->file('photo')
        );

        return redirect()->route('ranger.incidents.show', $incident)
            ->with('status', 'Laporan insiden berhasil dikirim.')
            ->with('incident_code', $incident->code);
    }

    public function show(Request $request, Incident $incident): View
    {
        $incident->load(['caseStatus', 'patrol']);
        $rangerId = $request->user()->id;
        $isReporter = $incident->reporter_id === $rangerId;
        $isAssigned = $incident->assignments()->where('ranger_id', $rangerId)->exists();

        if ($request->routeIs('ranger.cases.show')) {
            abort_unless($request->user()->isRanger() && $isAssigned, 403);
        } else {
            abort_unless($isReporter || ($incident->caseStatus->name !== 'Rejected' && (
                $incident->patrol?->ranger_id === $rangerId || $isAssigned
            )), 404);
        }

        $incident->load([
            'incidentType',
            'forestArea',
            'riskLevel',
            'evidences',
            'assignments.ranger',
            'statusHistories.fromStatus',
            'statusHistories.toStatus',
            'statusHistories.changedBy',
            'investigationUpdates.ranger',
            'investigationUpdates.handlingStatus',
            'investigationUpdates.evidences',
        ]);

        $statuses = CaseStatus::orderBy('sequence')->get();
        $currentStatus = $incident->caseStatus;
        $allowedHandlingStatuses = collect();
        if (in_array($currentStatus->name, ['Investigation/Response', 'Monitoring'], true)) {
            $allowedHandlingStatuses->push($currentStatus);
            $nextStatus = $statuses
                ->where('is_terminal', false)
                ->where('sequence', '>', $currentStatus->sequence)
                ->sortBy('sequence')
                ->first();
            if ($nextStatus) {
                $allowedHandlingStatuses->push($nextStatus);
            }
        }

        return view('ranger.incidents.show', compact('incident', 'statuses', 'allowedHandlingStatuses', 'isAssigned'));
    }

    public function startVerification(
        Request $request,
        Incident $incident,
        StartFieldVerification $action,
    ): RedirectResponse {
        try {
            $action->handle($request->user(), $incident);
        } catch (InvalidStatusTransitionException $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return to_route('ranger.cases.show', $incident)
            ->with('status', 'Verifikasi lapangan dimulai. Status berubah menjadi Investigation/Response.');
    }

    public function submitInvestigation(
        SubmitInvestigationUpdateRequest $request,
        Incident $incident,
        SubmitInvestigationUpdate $action,
    ): RedirectResponse {
        try {
            $action->handle(
                $request->user(),
                $incident,
                $request->validated(),
                $request->file('photo'),
            );
        } catch (InvalidStatusTransitionException $exception) {
            return back()->withErrors(['handling_status_id' => $exception->getMessage()]);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withInput($request->except(['photo']))->with('error', 'Pembaruan investigasi gagal disimpan. Silakan coba lagi.');
        }

        return to_route('ranger.cases.show', $incident)
            ->with('status', 'Pembaruan hasil investigasi berhasil dikirim.');
    }

    public function updateStatus(Request $request, Incident $incident, TransitionIncidentStatus $action): RedirectResponse
    {
        $request->validate([
            'to_status' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $action->handle(
            $request->user(),
            $incident,
            $request->input('to_status'),
            $request->only(['note'])
        );

        return back()->with('status', 'Status kasus berhasil diperbarui.');
    }
}
