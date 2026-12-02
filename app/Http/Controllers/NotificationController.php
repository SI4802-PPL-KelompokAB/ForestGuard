<?php

namespace App\Http\Controllers;

use App\Actions\Notifications\NotificationReadService;
use App\Models\AppNotification;
use App\Models\Incident;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('notifications.index', [
            'notifications' => $user->notifications()->orderByDesc('created_at')->paginate(20),
            'unreadNotificationCount' => $user->notifications()->unread()->count(),
        ]);
    }

    public function open(
        Request $request,
        string $notification,
        NotificationReadService $readService,
    ): RedirectResponse {
        $user = $request->user();
        $user->notifications()->whereKey($notification)->firstOrFail();

        try {
            $record = $readService->markRead(
                $user,
                $notification,
                $this->shouldSimulateStorageFailure($request),
            );
        } catch (Throwable $exception) {
            Log::error('Failed to mark notification as read.', [
                'user_id' => $user->id,
                'notification_id' => $notification,
                'exception' => $exception,
            ]);

            return to_route('notifications.index')
                ->with('error', 'Notifikasi gagal diperbarui. Silakan coba lagi.');
        }

        return $this->notificationDestination($user, $record);
    }

    public function markAllRead(Request $request, NotificationReadService $readService): RedirectResponse
    {
        $user = $request->user();

        try {
            $readService->markAllRead(
                $user,
                $this->shouldSimulateStorageFailure($request),
            );
        } catch (Throwable $exception) {
            Log::error('Failed to mark all notifications as read.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);

            return to_route('notifications.index')
                ->with('error', 'Notifikasi gagal diperbarui. Silakan coba lagi.');
        }

        return to_route('notifications.index')
            ->with('status', 'Semua notifikasi telah ditandai dibaca.');
    }

    private function notificationDestination(User $user, AppNotification $notification): RedirectResponse
    {
        $data = $notification->data;

        if (isset($data['incident_id'])) {
            $query = Incident::query()->whereKey($data['incident_id']);

            if ($user->isCitizen()) {
                $query->where('reporter_id', $user->id);
            } elseif ($user->isRanger()) {
                $query->whereHas('assignments', fn ($assignments) => $assignments->where('ranger_id', $user->id));
            } elseif (! $user->isAdmin()) {
                return to_route('notifications.index');
            }

            $incident = $query->first();
            if ($incident) {
                $route = $user->isCitizen()
                    ? 'citizen.incidents.show'
                    : ($user->isRanger() ? 'ranger.cases.show' : 'admin.incidents.show');

                return to_route($route, $incident);
            }
        }

        if ($user->isRanger() && isset($data['patrol_id'])) {
            $patrol = $user->patrols()->find($data['patrol_id']);
            if ($patrol) {
                return to_route('ranger.patrols.show', $patrol);
            }
        }

        return to_route('notifications.index')
            ->with('status', 'Notifikasi ditandai dibaca.');
    }

    private function shouldSimulateStorageFailure(Request $request): bool
    {
        return app()->environment(['local', 'testing', 'dusk.local'])
            && $request->boolean('_simulate_notification_failure');
    }
}
