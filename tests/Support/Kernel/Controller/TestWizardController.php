<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardRuntime;

final class TestWizardController extends AbstractController
{
    #[Route('/test-wizard/{id}', name: 'test_wizard', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $id, WizardRuntime $wizardRuntime): Response
    {
        if (! $request->hasSession()) {
            $request->setSession(new Session(new MockArraySessionStorage()));
        }
        $result = $wizardRuntime->run($request, $id);
        if ($result->notFound) {
            return new Response(null, Response::HTTP_NOT_FOUND);
        }

        if ($result->response !== null) {
            return $result->response;
        }

        return $this->render(
            '@YiggleFormWizard/submission/wizard/_widget_inner.html.twig',
            $result->viewData,
            new Response(null, $result->status)
        );
    }

    #[Route('/test-wizard-preview/{id}', name: 'fw_wizard_preview', methods: ['POST'])]
    public function preview(): Response
    {
        return new Response();
    }
}
