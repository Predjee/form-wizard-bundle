<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Website;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Submission\UserInterface\Flow\SubmissionFlow;

/**
 * @internal Controller responsible for rendering and processing submission flows.
 */
#[Route('/_hive/form/{id}', name: 'hive_form', methods: ['GET', 'POST'])]
final class SubmissionFlowController extends AbstractController
{
    public function __construct(
        private readonly SubmissionFlow $submissionFlow,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $result = $this->submissionFlow->run($request, $id);

        if ($result->notFound) {
            throw $this->createNotFoundException();
        }

        if ($result->response) {
            return $result->response;
        }

        $template = $request->headers->has('Turbo-Frame')
            ? '@YiggleHive/submission/flow/_widget.html.twig'
            : '@YiggleHive/submission/pages/form_flow_page.html.twig';

        return $this->render($template, [
            ...$result->viewData,
            'formAction' => $this->generateUrl('hive_form', [
                'id' => $id,
            ]),
        ], new Response(null, $result->status));
    }
}
