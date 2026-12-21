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
    // ## [PBI-14] Tampilkan daftar kasus yang ditugaskan kepada Ranger yang sedang login (/ranger/kasus)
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
        $activePatrol = $this->fetchActivePatrol($request->user());
        $sourceObservation = $this->fetchSourceObservation($request);

        return view('ranger.incidents.create', compact('incidentTypes', 'forestAreas', 'activePatrol', 'sourceObservation'));
    }

    private function fetchActivePatrol($user): ?Patrol
    {
        return Patrol::where('ranger_id', $user->id)
            ->where('status', PatrolStatus::InProgress)
            ->first();
    }

    private function fetchSourceObservation(Request $request): ?Observation
    {
        if (!$request->filled('observation')) {
            return null;
        }

        return Observation::with('patrol.forestArea')
            ->whereHas('patrol', fn ($query) => $query->where('ranger_id', $request->user()->id))
            ->findOrFail($request->integer('observation'));
    }

    public function store(StoreIncidentRequest $request, StoreIncidentReport $action): RedirectResponse
    {
        $validated = $request->validated();
        $this->validatePatrolAccess($request->user(), $validated);
        $this->assignActivePatrolIfNeeded($request->user(), $validated);

        $incident = $action->handle(
            $request->user(),
            $validated,
            $request->file('photo')
        );

        return redirect()->route('ranger.incidents.show', $incident)
            ->with('status', 'Laporan insiden berhasil dikirim.')
            ->with('incident_code', $incident->code);
    }

    private function validatePatrolAccess($user, array $validated): void
    {
        if (!empty($validated['patrol_id'])) {
            $user->patrols()->findOrFail($validated['patrol_id']);
        }
    }

    private function assignActivePatrolIfNeeded($user, array &$validated): void
    {
        if (!empty($validated['patrol_id'])) {
            return;
        }

        $activePatrol = Patrol::where('ranger_id', $user->id)
            ->where('status', PatrolStatus::InProgress)
            ->first();

        if ($activePatrol) {
            $validated['patrol_id'] = $activePatrol->id;
        }
    }

    public function show(Request $request, Incident $incident): View
    {
        $incident->load(['caseStatus', 'patrol']);
        $rangerId = $request->user()->id;
        $isReporter = $incident->reporter_id === $rangerId;
        $isAssigned = $incident->assignments()->where('ranger_id', $rangerId)->exists();

        $this->authorizeIncidentAccess($request, $incident, $isReporter, $isAssigned, $rangerId);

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
        $allowedHandlingStatuses = $this->resolveAllowedHandlingStatuses($incident->caseStatus, $statuses);

        return view('ranger.incidents.show', compact('incident', 'statuses', 'allowedHandlingStatuses', 'isAssigned'));
    }

    private function authorizeIncidentAccess(Request $request, Incident $incident, bool $isReporter, bool $isAssigned, int $rangerId): void
    {
        if ($request->routeIs('ranger.cases.show')) {
            abort_unless($request->user()->isRanger() && $isAssigned, 403);
        } else {
            abort_unless($isReporter || ($incident->caseStatus->name !== 'Rejected' && (
                $incident->patrol?->ranger_id === $rangerId || $isAssigned
            )), 404);
        }
    }

    // ## [PBI-16] Tentukan status penanganan berikutnya yang boleh dipilih Ranger (Investigation/Response -> Monitoring)
    private function resolveAllowedHandlingStatuses($currentStatus, $statuses)
    {
        $allowedHandlingStatuses = collect();

        if (!in_array($currentStatus->name, ['Investigation/Response', 'Monitoring'], true)) {
            return $allowedHandlingStatuses;
        }

        $allowedHandlingStatuses->push($currentStatus);
        $nextStatus = $statuses
            ->where('is_terminal', false)
            ->where('sequence', '>', $currentStatus->sequence)
            ->sortBy('sequence')
            ->first();

        if ($nextStatus) {
            $allowedHandlingStatuses->push($nextStatus);
        }

        return $allowedHandlingStatuses;
    }

    // ## [PBI-16] Tombol "Mulai verifikasi lapangan" Ranger: ubah status Assigned -> Investigation/Response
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

    // ## [PBI-16] Form "Tindakan" Ranger: kirim catatan investigasi, foto bukti, dan pindah status ke Monitoring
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
