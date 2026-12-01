<?php

namespace App\Support;

use App\Models\AppNotification;
use Illuminate\Notifications\Notification;

class AppDatabaseChannel
{
    public function send(mixed $notifiable, Notification $notification): ?AppNotification
    {
        if (! method_exists($notification, 'toAppDatabase')) {
            return null;
        }

        return $notifiable->appNotifications()->create([
            'type' => $notification::class,
            'data' => $notification->toAppDatabase($notifiable),
        ]);
    }
}
