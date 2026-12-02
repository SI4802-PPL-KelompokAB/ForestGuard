<?php

namespace App\Actions\Notifications;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NotificationReadService
{
    public function markRead(User $user, string $notificationId, bool $simulateFailure = false): AppNotification
    {
        return DB::transaction(function () use ($user, $notificationId, $simulateFailure): AppNotification {
            $notification = $user->notifications()
                ->whereKey($notificationId)
                ->lockForUpdate()
                ->firstOrFail();

            $notification->markAsRead();

            if ($simulateFailure) {
                throw new RuntimeException('Simulated notification storage failure.');
            }

            return $notification;
        });
    }

    public function markAllRead(User $user, bool $simulateFailure = false): int
    {
        return DB::transaction(function () use ($user, $simulateFailure): int {
            $updated = $user->notifications()
                ->unread()
                ->update(['read_at' => now()]);

            if ($simulateFailure) {
                throw new RuntimeException('Simulated notification storage failure.');
            }

            return $updated;
        });
    }
}
