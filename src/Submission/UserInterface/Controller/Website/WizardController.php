<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardRuntime;

/**
 * @internal Controller responsible for rendering and processing wizard flows.
 */
#[Route('/_wizard/{id}', name: 'fw_wizard', methods: ['GET', 'POST'])]
final class WizardController extends AbstractController
{
    public function __construct(
        private readonly WizardRuntime $wizardRuntime,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $result = $this->wizardRuntime->run($request, $id);

        if ($result->notFound) {
            throw $this->createNotFoundException();
        }

        if ($result->response) {
            return $result->response;
        }

        $template = $request->headers->has('Turbo-Frame')
            ? '@YiggleFormWizard/submission/wizard/_widget.html.twig'
            : '@YiggleFormWizard/submission/wizard/_widget_inner.html.twig';

        return $this->render($template, [
            ...$result->viewData,
            'formAction' => $this->generateUrl('fw_wizard', [
                'id' => $id,
            ]),
        ], new Response(null, $result->status));
    }
}
