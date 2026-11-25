<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Shared;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class RecordingBus implements MessageBusInterface
{
    /**
     * @var list<object>
     */
    public array $dispatched = [];

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $this->dispatched[] = $message;

        return Envelope::wrap($message, $stamps);
    }
}
