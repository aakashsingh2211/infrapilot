<?php

declare(strict_types=1);

namespace InfraPilot\Tests\Support;

use InfraPilot\Notify\Notifier;

/** Captures alert events instead of sending email/Telegram. */
final class RecordingNotifier extends Notifier
{
    /** @var list<array{0:string,1:array}> */
    public array $events = [];

    public function dispatch(array $alert, string $event): void
    {
        $this->events[] = [$event, $alert];
    }

    public function sendForRule(array $rule, array $alert, string $event, bool $escalation): void
    {
        $this->events[] = [$escalation ? 'escalation' : $event, $alert];
    }
}
