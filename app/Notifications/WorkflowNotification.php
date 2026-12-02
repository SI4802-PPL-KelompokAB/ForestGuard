<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class WorkflowNotification extends Notification
{
    /**
     * @param  array<string, int|string>  $data
     */
    public function __construct(
        private readonly array $data,
    ) {}

    public function via(object $notifiable): array
    {
        return ['appDatabase'];
    }

    /**
     * @return array<string, int|string>
     */
    public function toAppDatabase(object $notifiable): array
    {
        return $this->data;
    }
}
