<?php

namespace App\Modules\Notification\Contracts;

interface NotificationTransport
{
    public function channel(): string;

    public function send(string $channel, string $notification, int $sequence): void;

    public function authorize(string $channel, string $socket): array;
}
