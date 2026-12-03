<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardRuntime;

/**
 * A page that mounts a wizard with the public headers Sulu's cache lifetime enhancer sets, so tests can see what
 * Symfony's session listener leaves for a shared cache without Sulu's content stack.
 */
final class TestCachedPageController extends AbstractController
{
    #[Route('/test-cached-page/{id}', name: 'test_cached_page', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $id, WizardRuntime $wizardRuntime): Response
    {
        $result = $wizardRuntime->run($request, $id);
        if ($result->notFound) {
            return new Response(null, Response::HTTP_NOT_FOUND);
        }

        if ($result->response !== null) {
            return $result->response;
        }

        $response = $this->render('@YiggleFormWizard/submission/wizard/_widget.html.twig', $result->viewData, new Response(null, $result->status));
        $response->setPublic();
        $response->setSharedMaxAge(3600);

        return $response;
    }
}
