<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\AssignPatrol;
use App\Enums\PatrolStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePatrolRequest;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Patrol;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PatrolController extends Controller
{
    public function index(Request $request): View
    {
        $statusFilter = $this->resolveStatusFilter($request->string('status')->trim()->toString());
        $forestAreaFilter = $request->integer(
            'filter_forest_area_id',
            $request->integer('forest_area_id')
        );
        $search = $request->string('q')->trim()->toString();

        $patrolsQuery = $this->buildPatrolQuery($statusFilter, $forestAreaFilter, $search);
        $this->applySorting($patrolsQuery, $statusFilter);

        return view('admin.patrols.index', [
            'patrols' => $patrolsQuery->paginate(15)->withQueryString(),
            'statusFilter' => $statusFilter?->value,
            'forestAreaFilter' => $forestAreaFilter > 0 ? $forestAreaFilter : null,
            'search' => $search,
            'rangers' => User::where('is_active', true)->whereHas('role', fn ($query) => $query->where('name', Role::RANGER))->orderBy('name')->orderBy('id')->get(),
            'areas' => ForestArea::orderBy('name')->orderBy('id')->get(),
            'checkpoints' => Checkpoint::where('forest_area_id', $request->old('forest_area_id'))->whereHas('forestArea')->orderBy('code')->orderBy('id')->get(),
        ]);
    }

    private function buildPatrolQuery(?PatrolStatus $statusFilter, int $forestAreaFilter, string $search): \Illuminate\Database\Eloquent\Builder
    {
        $query = Patrol::with(['ranger', 'forestArea'])->withCount(['patrolCheckpoints', 'observations']);

        if ($statusFilter !== null) {
            $query->where('status', $statusFilter->value);
        }

        if ($forestAreaFilter > 0) {
            $query->where('forest_area_id', $forestAreaFilter);
        }

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('code', 'like', '%'.$search.'%')
                    ->orWhereHas('ranger', fn ($rangerQuery) => $rangerQuery->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('forestArea', fn ($areaQuery) => $areaQuery->where('name', 'like', '%'.$search.'%'));
            });
        }

        return $query;
    }

    private function applySorting(\Illuminate\Database\Eloquent\Builder $query, ?PatrolStatus $statusFilter): void
    {
        if ($statusFilter === PatrolStatus::Completed) {
            $query->orderByDesc('ended_at')->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }
    }

    public function checkpoints(ForestArea $area): JsonResponse
    {
        return response()->json($area->checkpoints()->orderBy('code')->orderBy('id')->get(['id', 'code', 'name']));
    }

    public function store(StorePatrolRequest $request, AssignPatrol $assignPatrol): RedirectResponse|JsonResponse
    {
        try {
            $patrol = $assignPatrol->handle($request->user(), $request->validated());
        } catch (QueryException $exception) {
            report($exception);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Penugasan belum dapat disimpan. Silakan coba kembali.'], 500);
            }

            return back()->withInput()->with('warning', 'Penugasan belum dapat disimpan. Silakan coba kembali.');
        }

        if ($request->expectsJson()) {
            return response()->json($patrol->load('patrolCheckpoints'), 201);
        }

        return redirect()->route('admin.patrols.index')->with('status', 'Patroli '.$patrol->code.' berhasil ditugaskan kepada '.$patrol->ranger->name.'.');
    }

    public function show(Patrol $patrol): View
    {
        return view('patrols.show', [
            'patrol' => $patrol
                ->load(['forestArea', 'ranger', 'creator', 'patrolCheckpoints.checkpoint', 'observations.evidences'])
                ->loadCount('tracks'),
        ]);
    }

    public function tracks(Patrol $patrol): JsonResponse
    {
        return response()->json([
            'patrol_id' => $patrol->id,
            'total_distance_km' => $patrol->total_distance_km,
            'tracks' => $patrol->tracks()->orderBy('recorded_at')->orderBy('id')->get(),
        ])->header('Cache-Control', 'no-store');
    }

    private function resolveStatusFilter(string $status): ?PatrolStatus
    {
        if ($status === '') {
            return null;
        }

        return match (strtolower($status)) {
            'completed', 'selesai' => PatrolStatus::Completed,
            'in_progress', 'berlangsung' => PatrolStatus::InProgress,
            'assigned', 'ditugaskan' => PatrolStatus::Assigned,
            default => PatrolStatus::tryFrom($status),
        };
    }
}
