<?php

namespace App\Support;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Sends email notifications without letting a mail failure undo or
 * break the action that triggered it, for example when the mail server
 * can't be reached. Failures are written to the log instead.
 */
class Notifier
{
    /**
     * @return bool whether every email was sent
     */
    public static function send(mixed $users, Notification $notification): bool
    {
        $sent = true;

        foreach (Collection::wrap($users)->filter() as $user) {
            try {
                $user->notify($notification);
            } catch (Throwable $exception) {
                report($exception);
                $sent = false;
            }
        }

        return $sent;
    }
}
