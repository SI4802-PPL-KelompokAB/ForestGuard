<?php

namespace App\Actions\Ranger;

use App\Actions\Evidence\EvidenceUploadData;
use App\Actions\Evidence\StoreEvidence;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\CaseStatus;
use App\Models\Evidence;
use App\Models\Incident;
use App\Models\InvestigationUpdate;
use App\Models\StatusHistory;
use App\Models\User;
use App\Support\NotificationDispatcher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitInvestigationUpdate
{
    public function __construct(
        private readonly StoreEvidence $storeEvidence,
        private readonly NotificationDispatcher $notificationDispatcher,
    ) {}

    public function handle(User $ranger, Incident $incident, array $data, ?UploadedFile $photo = null): InvestigationUpdate
    {
        $this->authorizeRanger($ranger);

        $evidence = null;

        try {
            return DB::transaction(function () use ($ranger, $incident, $data, $photo, &$evidence): InvestigationUpdate {
                $locked = $this->lockAndAuthorizeIncident($ranger, $incident);
                $existing = $this->checkIdempotency($data['client_uuid']);
                if ($existing) {
                    return $existing;
                }

                $target = $this->resolveAndValidateTargetStatus($locked->caseStatus, $data['handling_status_id']);
                $note = $this->validateNote($data['note']);

                $update = $this->createInvestigationUpdate($locked, $ranger, $data, $target, $note);

                if ($photo) {
                    $evidence = $this->storeUpdateEvidence($update, $photo, $ranger, $data['client_uuid']);
                }

                $this->syncIncidentStatusIfChanged($locked, $locked->caseStatus, $target, $ranger, $note);
                $this->notificationDispatcher->investigationUpdated($locked, $target->name);

                return $update->fresh(['ranger', 'handlingStatus', 'evidences']);
            });
        } catch (Throwable $exception) {
            $this->cleanupOrphanedEvidence($evidence);

            throw $exception;
        }
    }

    private function authorizeRanger(User $ranger): void
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403, 'Hanya Ranger aktif yang dapat memperbarui investigasi.');
    }

    private function checkIdempotency(string $clientUuid): ?InvestigationUpdate
    {
        return InvestigationUpdate::where('client_uuid', $clientUuid)->first();
    }

    private function createInvestigationUpdate(
        Incident $locked,
        User $ranger,
        array $data,
        CaseStatus $target,
        string $note
    ): InvestigationUpdate {
        return InvestigationUpdate::create([
            'client_uuid' => $data['client_uuid'],
            'incident_id' => $locked->id,
            'ranger_id' => $ranger->id,
            'note' => $note,
            'handling_status_id' => $target->id,
        ]);
    }

    private function storeUpdateEvidence(InvestigationUpdate $update, UploadedFile $photo, User $ranger, string $clientUuid): Evidence
    {
        return $this->storeEvidence->handle(new EvidenceUploadData([
            'parent' => $update,
            'file' => $photo,
            'uploader' => $ranger,
            'client_uuid' => $clientUuid,
        ]));
    }

    private function lockAndAuthorizeIncident(User $ranger, Incident $incident): Incident
    {
        $locked = Incident::with('caseStatus')->whereKey($incident->id)->lockForUpdate()->firstOrFail();

        abort_unless(
            $locked->assignments()->where('ranger_id', $ranger->id)->exists(),
            403,
            'Kasus ini tidak ditugaskan kepada Ranger yang bersangkutan.'
        );

        $currentName = $locked->caseStatus?->name;
        if (! in_array($currentName, ['Investigation/Response', 'Monitoring'], true)) {
            throw ValidationException::withMessages([
                'handling_status_id' => ['Mulai verifikasi lapangan sebelum mengirim pembaruan investigasi.'],
            ]);
        }

        return $locked;
    }

    private function resolveAndValidateTargetStatus(CaseStatus $current, int|string $handlingStatusId): CaseStatus
    {
        $target = CaseStatus::whereKey($handlingStatusId)->first();
        if (! $target) {
            throw ValidationException::withMessages([
                'handling_status_id' => ['Status penanganan tidak ditemukan.'],
            ]);
        }

        $next = CaseStatus::where('sequence', '>', $current->sequence)
            ->where('is_terminal', false)
            ->orderBy('sequence')
            ->first();

        $allowedNames = array_filter([$current->name, $next?->name]);

        if (! in_array($target->name, $allowedNames, true) || in_array($target->name, ['Resolved', 'Rejected'], true)) {
            throw new InvalidStatusTransitionException('Status penanganan harus sesuai urutan dan tidak boleh menyelesaikan atau menolak kasus.');
        }

        return $target;
    }

    private function validateNote(string $rawNote): string
    {
        $note = trim($rawNote);
        if ($note === '') {
            throw ValidationException::withMessages([
                'note' => ['Hasil investigasi wajib diisi.'],
            ]);
        }

        return $note;
    }

    private function syncIncidentStatusIfChanged(
        Incident $locked,
        CaseStatus $current,
        CaseStatus $target,
        User $ranger,
        string $note
    ): void {
        if ($target->id === $current->id) {
            return;
        }

        $locked->update(['case_status_id' => $target->id]);
        StatusHistory::create([
            'incident_id' => $locked->id,
            'from_status_id' => $current->id,
            'to_status_id' => $target->id,
            'changed_by' => $ranger->id,
            'note' => $note,
            'changed_at' => now(),
        ]);
    }

    private function cleanupOrphanedEvidence(?Evidence $evidence): void
    {
        if (! $evidence instanceof Evidence) {
            return;
        }

        $diskName = config('filesystems.evidence_disk', 's3');
        Storage::disk($diskName)->delete($evidence->file_path);
        $evidence->delete();
    }
}
