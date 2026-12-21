<?php

namespace App\Actions\Incidents;

use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\Role;
use App\Models\User;
use App\Support\NotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// ## [PBI-14] Pekerja utama untuk menugaskan Ranger ke kasus Verified
class AssignIncidentRangers
{
    public function __construct(
        private readonly TransitionIncidentStatus $transitionIncidentStatus,
        private readonly NotificationDispatcher $notificationDispatcher,
    ) {}

    /**
     * Assign one or more active Rangers to a Verified incident and transition status to Assigned.
     *
     * @param  array<int, int|string>  $rangerIds
     *
     * @throws InvalidStatusTransitionException|ValidationException
     */
    // ## Titik masuk utama: cek hak akses Admin, rapikan ID Ranger, lalu jalankan penyimpanan dalam transaksi database
    public function handle(User $actor, Incident $incident, array $rangerIds, ?string $note = null): Incident
    {
        $this->authorizeActor($actor);
        $normalizedIds = $this->normalizeAndValidateRangerIds($rangerIds);

        return DB::transaction(function () use ($actor, $incident, $normalizedIds, $note): Incident {
            return $this->executeAssignment($actor, $incident, $normalizedIds, $note);
        });
    }

    private function authorizeActor(User $actor): void
    {
        abort_unless($actor->isAdmin() && $actor->isUsable(), 403, 'Hanya Administrator aktif yang dapat menugaskan Ranger.');
    }

    /**
     * @param  array<int, int|string>  $rangerIds
     * @return array<int, int>
     */
    private function normalizeAndValidateRangerIds(array $rangerIds): array
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $rangerIds)));

        if ($normalizedIds === []) {
            throw ValidationException::withMessages([
                'ranger_ids' => ['Minimal satu Ranger harus dipilih.'],
            ]);
        }

        return $normalizedIds;
    }

    /**
     * @param  array<int, int>  $normalizedIds
     */
    // ## Proses inti: kunci baris kasus, cek status harus Verified, simpan penugasan, ubah status ke Assigned, dan kirim notifikasi
    private function executeAssignment(User $actor, Incident $incident, array $normalizedIds, ?string $note): Incident
    {
        $lockedIncident = Incident::with(['caseStatus'])->whereKey($incident->id)->lockForUpdate()->firstOrFail();

        $this->validateIncidentStatus($lockedIncident);
        $validRangerIds = $this->validateAndFetchActiveRangers($normalizedIds);

        $this->createAssignments($lockedIncident, $validRangerIds, $actor);
        $this->transitionToAssignedStatus($actor, $lockedIncident, $note);
        $this->notificationDispatcher->incidentAssigned($lockedIncident);

        return $this->refreshIncident($lockedIncident);
    }

    private function validateIncidentStatus(Incident $lockedIncident): void
    {
        if ($lockedIncident->caseStatus?->name !== 'Verified') {
            throw new InvalidStatusTransitionException('Penugasan Ranger hanya dapat dilakukan pada kasus berstatus Verified.');
        }
    }

    /**
     * @param  array<int, int>  $normalizedIds
     * @return array<int, int>
     */
    // ## Pastikan semua ID yang dipilih benar-benar Ranger yang aktif (bukan Admin/Warga atau akun nonaktif)
    private function validateAndFetchActiveRangers(array $normalizedIds): array
    {
        $validRangerIds = User::query()
            ->whereIn('id', $normalizedIds)
            ->where('is_active', true)
            ->whereHas('role', fn ($query) => $query->where('name', Role::RANGER))
            ->pluck('id')
            ->all();

        if (count($validRangerIds) !== count($normalizedIds)) {
            throw ValidationException::withMessages([
                'ranger_ids' => ['Terdapat petugas yang dipilih tidak valid atau sudah tidak aktif.'],
            ]);
        }

        return $validRangerIds;
    }

    /**
     * @param  array<int, int>  $validRangerIds
     */
    // ## Simpan daftar Ranger yang ditugaskan ke tabel incident_assignments (cegah duplikat pakai firstOrCreate)
    private function createAssignments(Incident $lockedIncident, array $validRangerIds, User $actor): void
    {
        $assignedAt = now();

        foreach ($validRangerIds as $rangerId) {
            IncidentAssignment::firstOrCreate(
                [
                    'incident_id' => $lockedIncident->id,
                    'ranger_id' => $rangerId,
                ],
                [
                    'assigned_by' => $actor->id,
                    'assigned_at' => $assignedAt,
                ]
            );
        }
    }

    // ## Panggil TransitionIncidentStatus (PBI-16) untuk memindahkan status Verified -> Assigned dan catat riwayatnya
    private function transitionToAssignedStatus(User $actor, Incident $lockedIncident, ?string $note): void
    {
        $this->transitionIncidentStatus->handle($actor, $lockedIncident, 'Assigned', [
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
        ]);
    }

    private function refreshIncident(Incident $lockedIncident): Incident
    {
        return $lockedIncident->fresh([
            'caseStatus',
            'assignments.ranger',
            'assignments.assignedBy',
            'statusHistories',
        ]);
    }
}
