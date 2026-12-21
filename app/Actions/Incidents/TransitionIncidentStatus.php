<?php

namespace App\Actions\Incidents;

use App\Exceptions\InvalidStatusTransitionException;
use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\RiskLevel;
use App\Models\StatusHistory;
use App\Models\User;
use App\Support\NotificationDispatcher;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// ## [PBI-16] Pengatur aturan perpindahan status kasus (State Machine) dari awal sampai Resolved
class TransitionIncidentStatus
{
    public function __construct(
        private readonly NotificationDispatcher $notificationDispatcher,
    ) {}

    /**
     * Allowed status transitions matrix.
     *
     * @var array<string, array<string>>
     */
    protected array $allowedTransitions = [
        'Reported' => ['Under Verification'],
        'Under Verification' => ['Verified', 'Rejected'],
        'Verified' => ['Assigned'],
        'Assigned' => ['Investigation/Response'],
        'Investigation/Response' => ['Monitoring'],
        'Monitoring' => ['Resolved'],
    ];

    /**
     * Handle transition of incident case status.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidStatusTransitionException|ValidationException
     */
    // ## Jalankan perpindahan status dalam 1 transaksi database supaya aman kalau ada error di tengah jalan
    public function handle(User $actor, Incident $incident, string $targetStatusName, array $data = []): Incident
    {
        $this->authorizeActor($actor, $targetStatusName);

        return DB::transaction(function () use ($actor, $incident, $targetStatusName, $data): Incident {
            return $this->executeTransition($actor, $incident, $targetStatusName, $data);
        });
    }

    private function authorizeActor(User $actor, string $targetStatusName): void
    {
        abort_unless($actor->isUsable(), 403, 'Akun pengguna tidak aktif.');

        if (in_array($targetStatusName, ['Under Verification', 'Verified', 'Rejected'], true)) {
            abort_unless($actor->isAdmin(), 403, 'Hanya Administrator yang dapat memverifikasi laporan.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function executeTransition(User $actor, Incident $incident, string $targetStatusName, array $data): Incident
    {
        $lockedIncident = Incident::with(['caseStatus'])->whereKey($incident->id)->lockForUpdate()->firstOrFail();
        $currentStatus = $lockedIncident->caseStatus;

        $targetStatus = $this->resolveAndAuthorizeTarget($actor, $lockedIncident, $currentStatus, $targetStatusName);
        $normalizedData = $this->normalizeAndValidateTransitionData($lockedIncident, $targetStatusName, $data);

        $this->applyStatusChanges($lockedIncident, $targetStatus, $targetStatusName, $normalizedData);
        $this->recordStatusHistory($lockedIncident, $currentStatus, $targetStatus, $actor, $targetStatusName, $normalizedData);
        $this->dispatchTransitionNotifications($lockedIncident, $targetStatusName);

        return $lockedIncident->fresh(['caseStatus', 'statusHistories', 'riskLevel']);
    }

    private function resolveAndAuthorizeTarget(
        User $actor,
        Incident $lockedIncident,
        CaseStatus $currentStatus,
        string $targetStatusName
    ): CaseStatus {
        $this->validateNotTerminal($currentStatus);

        $targetStatus = $this->findTargetStatus($targetStatusName);
        $this->validateTransitionAllowed($currentStatus, $targetStatusName);
        $this->validateRolePermission($actor, $lockedIncident, $currentStatus->name, $targetStatusName);

        return $targetStatus;
    }

    // ## Cek apakah status sekarang sudah terminal (Resolved/Rejected); kalau iya, kunci mati dan tolak perubahan
    private function validateNotTerminal(CaseStatus $currentStatus): void
    {
        if ($currentStatus->is_terminal) {
            throw new InvalidStatusTransitionException('Kasus yang telah selesai atau ditolak tidak dapat diubah statusnya lagi.');
        }
    }

    private function findTargetStatus(string $targetStatusName): CaseStatus
    {
        $targetStatus = CaseStatus::where('name', $targetStatusName)->first();

        if (! $targetStatus) {
            throw new InvalidStatusTransitionException("Status tujuan '{$targetStatusName}' tidak ditemukan.");
        }

        return $targetStatus;
    }

    private function validateTransitionAllowed(CaseStatus $currentStatus, string $targetStatusName): void
    {
        $allowedTargets = $this->allowedTransitions[$currentStatus->name] ?? [];

        if (! in_array($targetStatusName, $allowedTargets, true)) {
            throw new InvalidStatusTransitionException(
                "Transisi status dari {$currentStatus->name} ke {$targetStatusName} tidak diizinkan."
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeAndValidateTransitionData(Incident $lockedIncident, string $targetStatusName, array $data): array
    {
        if ($targetStatusName === 'Rejected' && is_string($data['reject_reason'] ?? null)) {
            $data['reject_reason'] = trim($data['reject_reason']);
        }

        $this->validateRequirements($targetStatusName, $data);

        if ($targetStatusName === 'Assigned' && ! $lockedIncident->assignments()->exists()) {
            throw ValidationException::withMessages([
                'ranger_ids' => ['Minimal satu Ranger harus ditugaskan sebelum status menjadi Assigned.'],
            ]);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    // ## Simpan perubahan status ke tabel incidents (kalau Resolved, simpan catatan penyelesaian & jam tutup resolved_at)
    private function applyStatusChanges(
        Incident $lockedIncident,
        CaseStatus $targetStatus,
        string $targetStatusName,
        array $data
    ): void {
        $lockedIncident->case_status_id = $targetStatus->id;

        if ($targetStatusName === 'Verified') {
            $lockedIncident->risk_level_id = $this->verificationRisk($data)->id;
        } elseif ($targetStatusName === 'Rejected') {
            $lockedIncident->reject_reason = $data['reject_reason'];
        } elseif ($targetStatusName === 'Resolved') {
            $lockedIncident->resolution_note = $data['resolution_note'];
            $lockedIncident->resolved_at = now();
        }

        $lockedIncident->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    // ## Catat jejak audit setiap perubahan status ke tabel status_histories
    private function recordStatusHistory(
        Incident $lockedIncident,
        CaseStatus $currentStatus,
        CaseStatus $targetStatus,
        User $actor,
        string $targetStatusName,
        array $data
    ): void {
        $note = match ($targetStatusName) {
            'Rejected' => $data['reject_reason'],
            'Resolved' => $data['note'] ?? $data['resolution_note'],
            default => $data['note'] ?? null,
        };

        StatusHistory::create([
            'incident_id' => $lockedIncident->id,
            'from_status_id' => $currentStatus->id,
            'to_status_id' => $targetStatus->id,
            'changed_by' => $actor->id,
            'note' => $note,
            'changed_at' => now(),
        ]);
    }

    private function dispatchTransitionNotifications(Incident $lockedIncident, string $targetStatusName): void
    {
        if (in_array($targetStatusName, ['Verified', 'Rejected'], true)) {
            $this->notificationDispatcher->incidentVerificationDecided($lockedIncident, $targetStatusName);
        }

        if ($targetStatusName === 'Resolved') {
            $this->notificationDispatcher->incidentResolved($lockedIncident);
        }
    }

    /**
     * Validate role authorization for status transition.
     */
    protected function validateRolePermission(User $actor, Incident $incident, string $fromStatus, string $toStatus): void
    {
        if ($actor->isCitizen()) {
            abort(403, 'Warga tidak memiliki hak untuk mengubah status kasus insiden.');
        }

        if ($actor->isRanger()) {
            $this->validateRangerTransition($fromStatus, $toStatus);

            return;
        }

        if (! $actor->isAdmin()) {
            abort(403, 'Hanya Administrator yang memiliki wewenang mengelola status ini.');
        }
    }

    private function validateRangerTransition(string $fromStatus, string $toStatus): void
    {
        $allowedForRanger = [
            'Assigned' => 'Investigation/Response',
            'Investigation/Response' => 'Monitoring',
        ];

        if (($allowedForRanger[$fromStatus] ?? null) !== $toStatus) {
            abort(403, 'Petugas Ranger tidak memiliki wewenang untuk transisi status ini.');
        }
    }

    /**
     * Validate specific data requirements for the target status.
     *
     * @param  array<string, mixed>  $data
     */
    protected function validateRequirements(string $targetStatus, array $data): void
    {
        if ($targetStatus === 'Rejected') {
            $this->validateRejectReason($data['reject_reason'] ?? null);
        }

        if ($targetStatus === 'Resolved') {
            $this->validateResolutionNote(trim((string) ($data['resolution_note'] ?? '')));
        }
    }

    private function validateRejectReason(mixed $reason): void
    {
        if (! is_string($reason) || $reason === '') {
            throw ValidationException::withMessages(['reject_reason' => ['Alasan penolakan laporan wajib diisi.']]);
        }

        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reject_reason' => ['Alasan penolakan minimal harus 10 karakter.']]);
        }

        if (mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reject_reason' => ['Alasan penolakan maksimal 1000 karakter.']]);
        }
    }

    private function validateResolutionNote(string $resolution): void
    {
        if (empty($resolution)) {
            throw ValidationException::withMessages(['resolution_note' => ['Catatan penyelesaian wajib diisi saat menutup kasus.']]);
        }

        if (mb_strlen($resolution) < 10) {
            throw ValidationException::withMessages(['resolution_note' => ['Catatan penyelesaian minimal harus 10 karakter.']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function verificationRisk(array $data): RiskLevel
    {
        $riskId = filter_var($data['risk_level_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $risk = $riskId ? RiskLevel::active()->sharedLock()->find($riskId) : null;

        if (! $risk) {
            throw ValidationException::withMessages(['risk_level_id' => 'Pilih tingkat risiko yang aktif.']);
        }

        if (isset($data['risk_snapshot'])) {
            try {
                $options = json_decode(Crypt::decryptString($data['risk_snapshot']), true);
            } catch (DecryptException) {
                $options = [];
            }

            if (($options[$riskId] ?? null) !== $risk->attributesToArray()) {
                throw ValidationException::withMessages([
                    'risk_level_id' => 'Pilihan risiko sudah berubah. Pilih kembali tingkat risiko dari daftar terbaru.',
                ]);
            }
        }

        return $risk;
    }
}
