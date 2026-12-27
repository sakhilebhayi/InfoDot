<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use ReflectionClass;

/**
 * Saves a notification in the database under its short class name, unread.
 */
class DatabaseNotificationChannel
{
    public function send($notifiable, Notification $notification)
    {
        $data = $notification->toArray($notifiable);

        return $notifiable->routeNotificationFor('database')->create([
            'id' => $notification->id,
            'type' => (new ReflectionClass($notification))->getShortName(),
            'data' => $data,
            'read_at' => null,
        ]);
    }
}
