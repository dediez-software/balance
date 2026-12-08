<?php

declare(strict_types=1);

namespace App\Notifications\Application\Notification;

interface NotificationBodySanitizer
{
    public function sanitize(string $body): string;
}
