<?php

namespace App\Actions\Ranger;

use App\Enums\PatrolStatus;
use App\Exceptions\PatrolConflict;
use App\Models\PatrolTrack;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RecordPatrolTrack
{
    /**
     * Record one or more track points for an in-progress patrol and update total distance.
     *
     * @param  array<int, array{client_uuid: string, latitude: float|string, longitude: float|string, recorded_at?: string|CarbonImmutable|null}>  $points
     * @return Collection<int, PatrolTrack>
     */
    public function handle(User $ranger, int $patrolId, array $points): Collection
    {
        $this->authorizeRanger($ranger);

        return DB::transaction(function () use ($ranger, $patrolId, $points): Collection {
            return $this->recordTracks($ranger, $patrolId, $points);
        }, 3);
    }

    private function authorizeRanger(User $ranger): void
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403);
    }

    /**
     * @param  array<int, array{client_uuid: string, latitude: float|string, longitude: float|string, recorded_at?: string|CarbonImmutable|null}>  $points
     * @return Collection<int, PatrolTrack>
     */
    private function recordTracks(User $ranger, int $patrolId, array $points): Collection
    {
        $lockedRanger = $this->lockRanger($ranger);
        $patrol = $this->lockPatrol($lockedRanger, $patrolId);
        $this->validatePatrolStatus($patrol);

        $sortedPoints = $this->sortPointsChronologically($points);
        $lastTrack = $this->getLastTrack($patrol);

        [$results, $accumulatedDistance] = $this->processTrackPoints($patrol, $sortedPoints, $lastTrack);

        $this->updatePatrolDistance($patrol, $accumulatedDistance);

        return $results;
    }

    private function lockRanger(User $ranger): User
    {
        $lockedRanger = User::withTrashed()->whereKey($ranger->id)->lockForUpdate()->firstOrFail();
        abort_unless($lockedRanger->isRanger() && $lockedRanger->isUsable(), 403);

        return $lockedRanger;
    }

    private function lockPatrol(User $lockedRanger, int $patrolId)
    {
        return $lockedRanger->patrols()->whereKey($patrolId)->lockForUpdate()->firstOrFail();
    }

    private function validatePatrolStatus($patrol): void
    {
        if ($patrol->status !== PatrolStatus::InProgress) {
            throw new PatrolConflict('Titik rute hanya dapat dicatat saat patroli berstatus sedang berlangsung.');
        }
    }

    /**
     * @param  array<int, array{client_uuid: string, latitude: float|string, longitude: float|string, recorded_at?: string|CarbonImmutable|null}>  $points
     * @return array<int, array{client_uuid: string, latitude: float|string, longitude: float|string, recorded_at?: string|CarbonImmutable|null}>
     */
    private function sortPointsChronologically(array $points): array
    {
        usort($points, function (array $a, array $b): int {
            $timeA = isset($a['recorded_at']) ? strtotime((string) $a['recorded_at']) : 0;
            $timeB = isset($b['recorded_at']) ? strtotime((string) $b['recorded_at']) : 0;

            return $timeA <=> $timeB;
        });

        return $points;
    }

    private function getLastTrack($patrol): ?PatrolTrack
    {
        return $patrol->tracks()->orderByDesc('recorded_at')->orderByDesc('id')->first();
    }

    /**
     * @param  array<int, array{client_uuid: string, latitude: float|string, longitude: float|string, recorded_at?: string|CarbonImmutable|null}>  $sortedPoints
     * @return array{0: Collection<int, PatrolTrack>, 1: float}
     */
    private function processTrackPoints($patrol, array $sortedPoints, ?PatrolTrack $lastTrack): array
    {
        $accumulatedDistanceKm = 0.0;
        $results = collect();

        foreach ($sortedPoints as $point) {
            $existing = $this->findExistingTrack($point['client_uuid']);

            if ($existing) {
                $results->push($existing);
                continue;
            }

            $newTrack = $this->createTrackPoint($patrol, $point);

            if ($lastTrack) {
                $accumulatedDistanceKm += $this->calculateDistanceBetween($lastTrack, $newTrack);
            }

            $lastTrack = $newTrack;
            $results->push($newTrack);
        }

        return [$results, $accumulatedDistanceKm];
    }

    private function findExistingTrack(string $clientUuid): ?PatrolTrack
    {
        return PatrolTrack::where('client_uuid', $clientUuid)->first();
    }

    /**
     * @param  array{client_uuid: string, latitude: float|string, longitude: float|string, recorded_at?: string|CarbonImmutable|null}  $point
     */
    private function createTrackPoint($patrol, array $point): PatrolTrack
    {
        $recordedAt = isset($point['recorded_at']) && $point['recorded_at'] !== null
            ? CarbonImmutable::parse($point['recorded_at'], 'UTC')
            : now('UTC');

        return $patrol->tracks()->create([
            'client_uuid' => $point['client_uuid'],
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'recorded_at' => $recordedAt,
        ]);
    }

    private function calculateDistanceBetween(PatrolTrack $from, PatrolTrack $to): float
    {
        return $this->calculateHaversineDistance(
            (float) $from->latitude,
            (float) $from->longitude,
            (float) $to->latitude,
            (float) $to->longitude
        );
    }

    private function updatePatrolDistance($patrol, float $accumulatedDistanceKm): void
    {
        if ($accumulatedDistanceKm > 0) {
            $currentDistance = (float) ($patrol->total_distance_km ?? 0.0);
            $patrol->total_distance_km = round($currentDistance + $accumulatedDistanceKm, 3);
            $patrol->save();
        }
    }

    /**
     * Calculate the great-circle distance between two points in kilometers using Haversine formula.
     */
    public function calculateHaversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371.0;

        $latFrom = deg2rad($lat1);
        $lonFrom = deg2rad($lon1);
        $latTo = deg2rad($lat2);
        $lonTo = deg2rad($lon2);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(
            pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)
        ));

        return $angle * $earthRadiusKm;
    }
}
