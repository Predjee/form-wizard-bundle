<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Application\Check;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\LogicException as MessengerLogicException;
use Symfony\Component\Messenger\HandleTrait;

/**
 * {@see HandleTrait} for commands whose result the caller needs: a command routed to a transport by the host raises
 * {@see Misconfiguration} instead of Messenger's "handled zero times".
 *
 * @internal
 */
trait HandlesSynchronously
{
    use HandleTrait;

    private function handleSynchronously(Envelope $envelope): mixed
    {
        try {
            return $this->handle($envelope);
        } catch (MessengerLogicException $exception) {
            throw Misconfiguration::synchronousMessage($envelope->getMessage()::class, $exception);
        }
    }
}
