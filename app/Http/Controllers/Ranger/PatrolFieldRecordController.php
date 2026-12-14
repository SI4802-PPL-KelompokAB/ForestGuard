<?php

namespace App\Http\Controllers\Ranger;

use App\Actions\Ranger\RecordPatrolCheckpoint;
use App\Actions\Ranger\StoreObservation;
use App\Exceptions\PatrolConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ranger\StoreObservationRequest;
use App\Models\Patrol;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PatrolFieldRecordController extends Controller
{
    public function checkpoint(Request $request, int $patrol, int $plannedCheckpoint, RecordPatrolCheckpoint $action): JsonResponse
    {
        $request->user()->patrols()->findOrFail($patrol);
        $coordinates = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return $this->runPatrolMutation(
            $request->user(),
            $patrol,
            'patrolCheckpoints.checkpoint',
            fn (): array => [
                'message' => 'Kunjungan checkpoint tersimpan.',
                'checkpoint' => $action->handle($request->user(), $patrol, $plannedCheckpoint, $coordinates),
            ],
            function (Patrol $patrolModel): array {
                return [
                    'checkpoints_html' => view('patrols._checkpoints', ['patrol' => $patrolModel])->render(),
                    'unvisited_count' => $patrolModel->patrolCheckpoints->whereNull('visited_at')->count(),
                    'total_distance_km' => $patrolModel->total_distance_km,
                ];
            },
            200,
        );
    }

    public function observation(StoreObservationRequest $request, int $patrol, StoreObservation $action): JsonResponse
    {
        return $this->runPatrolMutation(
            $request->user(),
            $patrol,
            'observations.evidences',
            fn (): array => [
                'message' => 'Observasi lapangan tersimpan.',
                'observation' => $action->handle($request->user(), $patrol, $request->validated(), $request->file('photo')),
            ],
            function (Patrol $patrolModel): array {
                return [
                    'observations_html' => view('patrols._observations', ['patrol' => $patrolModel])->render(),
                    'next_client_uuid' => (string) Str::uuid(),
                ];
            },
            201,
        );
    }

    /**
     * @param  callable(): array<string, mixed>  $mutate
     * @param  callable(Patrol): array<string, mixed>  $extraPayload
     */
    private function runPatrolMutation(
        User $user,
        int $patrolId,
        string $relation,
        callable $mutate,
        callable $extraPayload,
        int $status,
    ): JsonResponse {
        try {
            $result = $mutate();
        } catch (PatrolConflict $exception) {
            return response()->json(['message' => $exception->getMessage()], 409)->header('Cache-Control', 'no-store');
        }

        $patrolModel = $user->patrols()->with($relation)->findOrFail($patrolId);

        return response()->json(array_merge($result, $extraPayload($patrolModel)), $status)
            ->header('Cache-Control', 'no-store');
    }
}
