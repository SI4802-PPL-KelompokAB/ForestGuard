<?php

namespace App\Actions\Ranger;

use App\Actions\Evidence\StoreEvidence;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\CaseStatus;
use App\Models\Evidence;
use App\Models\Incident;
use App\Models\InvestigationUpdate;
use App\Models\StatusHistory;
use App\Models\User;
use App\Notifications\FieldInvestigationUpdated;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubmitInvestigationUpdate
{
    public function __construct(
        private readonly StoreEvidence $storeEvidence,
    ) {}

    public function handle(User $ranger, Incident $incident, array $data, ?UploadedFile $photo = null): InvestigationUpdate
    {
        abort_unless($ranger->isRanger() && $ranger->isUsable(), 403, 'Hanya Ranger aktif yang dapat memperbarui investigasi.');

        $evidence = null;

        try {
            return DB::transaction(function () use ($ranger, $incident, $data, $photo, &$evidence): InvestigationUpdate {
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

                $existing = InvestigationUpdate::where('client_uuid', $data['client_uuid'])->first();
                if ($existing) {
                    return $existing;
                }

                $target = CaseStatus::whereKey($data['handling_status_id'])->first();
                if (! $target) {
                    throw ValidationException::withMessages([
                        'handling_status_id' => ['Status penanganan tidak ditemukan.'],
                    ]);
                }

                $current = $locked->caseStatus;
                $next = CaseStatus::where('sequence', '>', $current->sequence)
                    ->where('is_terminal', false)
                    ->orderBy('sequence')
                    ->first();

                $allowedNames = [$current->name];
                if ($next) {
                    $allowedNames[] = $next->name;
                }

                if (! in_array($target->name, $allowedNames, true) || in_array($target->name, ['Resolved', 'Rejected'], true)) {
                    throw new InvalidStatusTransitionException('Status penanganan harus sesuai urutan dan tidak boleh menyelesaikan atau menolak kasus.');
                }

                $note = trim($data['note']);
                if ($note === '') {
                    throw ValidationException::withMessages([
                        'note' => ['Hasil investigasi wajib diisi.'],
                    ]);
                }

                $update = InvestigationUpdate::create([
                    'client_uuid' => $data['client_uuid'],
                    'incident_id' => $locked->id,
                    'ranger_id' => $ranger->id,
                    'note' => $note,
                    'handling_status_id' => $target->id,
                ]);

                if ($photo) {
                    $evidence = $this->storeEvidence->handle(
                        $update,
                        $photo,
                        $ranger,
                        (string) $data['client_uuid'],
                        null,
                        null,
                        'photo'
                    );
                }

                if ($target->id !== $current->id) {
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

                $admins = User::query()
                    ->whereHas('role', fn ($query) => $query->where('name', 'admin'))
                    ->where('is_active', true)
                    ->get();

                DB::afterCommit(function () use ($admins, $ranger, $locked, $target): void {
                    foreach ($admins as $admin) {
                        $admin->notifyNow(new FieldInvestigationUpdated($locked, $ranger, $target->name));
                    }
                });

                return $update->fresh(['ranger', 'handlingStatus', 'evidences']);
            });
        } catch (Throwable $exception) {
            if ($evidence instanceof Evidence) {
                $diskName = config('filesystems.evidence_disk', 's3');
                Storage::disk($diskName)->delete($evidence->file_path);
                $evidence->delete();
            }

            throw $exception;
        }
    }
}
