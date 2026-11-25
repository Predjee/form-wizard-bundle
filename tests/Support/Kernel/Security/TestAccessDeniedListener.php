<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Security;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[AsEventListener(priority: 1024)]
final class TestAccessDeniedListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        if (! $event->getThrowable() instanceof AccessDeniedHttpException) {
            return;
        }

        $event->setResponse(new Response(status: Response::HTTP_FORBIDDEN));
        $event->stopPropagation();
    }
}
