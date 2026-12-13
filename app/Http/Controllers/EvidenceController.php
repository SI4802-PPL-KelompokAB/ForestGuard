<?php

namespace App\Http\Controllers;

use App\Models\Evidence;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceController extends Controller
{
    /**
     * Akses berkas bukti foto lapangan melalui temporary signed URL berumur 5 menit.
     */
    public function __invoke(Request $request, Evidence $evidence): RedirectResponse|StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user || ! $user->isUsable()) {
            abort(403, 'Akun pengguna tidak aktif.');
        }

        if (! $this->canAccessEvidence($user, $evidence)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat bukti ini.');
        }

        return $this->redirectToSignedUrl($evidence);
    }

    private function canAccessEvidence(User $user, Evidence $evidence): bool
    {
        if ($user->isAdmin() || $evidence->uploaded_by === $user->id) {
            return true;
        }

        return $this->canAccessIncidentEvidence($user, $evidence)
            || $this->canAccessObservationEvidence($user, $evidence)
            || $this->canAccessInvestigationEvidence($user, $evidence);
    }

    private function canAccessIncidentEvidence(User $user, Evidence $evidence): bool
    {
        $incident = $evidence->incident_id !== null ? $evidence->incident : null;
        if ($incident === null) {
            return false;
        }

        return $incident->reporter_id === $user->id
            || $incident->assignments()->where('ranger_id', $user->id)->exists()
            || ($incident->patrol !== null && $incident->patrol->ranger_id === $user->id);
    }

    private function canAccessObservationEvidence(User $user, Evidence $evidence): bool
    {
        $observation = $evidence->observation_id !== null ? $evidence->observation : null;

        return $user->isRanger()
            && $observation?->patrol !== null
            && $observation->patrol->ranger_id === $user->id;
    }

    private function canAccessInvestigationEvidence(User $user, Evidence $evidence): bool
    {
        $update = $evidence->update_id !== null ? $evidence->investigationUpdate : null;
        if (! $user->isRanger() || $update === null) {
            return false;
        }

        return $update->ranger_id === $user->id
            || ($update->incident !== null && $update->incident->assignments()->where('ranger_id', $user->id)->exists());
    }

    /**
     * Menghasilkan temporary signed URL berumur 5 menit dan mengarahkan pengguna.
     */
    private function redirectToSignedUrl(Evidence $evidence): RedirectResponse|StreamedResponse
    {
        if ($evidence->incident_id !== null && Str::startsWith($evidence->file_path, 'evidences/incidents/')) {
            $legacyDisk = Storage::disk('public');

            if ($legacyDisk->fileExists($evidence->file_path)) {
                return $legacyDisk->response($evidence->file_path, headers: ['Cache-Control' => 'private, no-store']);
            }
        }

        $diskName = config('filesystems.evidence_disk', 's3');
        $disk = Storage::disk($diskName);

        $temporaryUrl = $disk->temporaryUrl(
            $evidence->file_path,
            now()->addMinutes(5)
        );

        return redirect()->away($temporaryUrl);
    }
}
