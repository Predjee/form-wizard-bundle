<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Kernel\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Submission\UserInterface\Flow\SubmissionFlow;

final class TestFlowController extends AbstractController
{
    #[Route('/test-wizard/{id}', name: 'test_wizard', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $id, SubmissionFlow $submissionFlow): Response
    {
        if (! $request->hasSession()) {
            $request->setSession(new Session(new MockArraySessionStorage()));
        }
        $result = $submissionFlow->run($request, $id);
        if ($result->notFound) {
            return new Response(null, Response::HTTP_NOT_FOUND);
        }

        if ($result->response !== null) {
            return $result->response;
        }

        return $this->render(
            '@YiggleHive/submission/flow/_widget_inner.html.twig',
            $result->viewData,
            new Response(null, $result->status)
        );
    }

    #[Route('/test-wizard-preview/{id}', name: 'hive_receipt_preview', methods: ['POST'])]
    public function preview(): Response
    {
        return new Response();
    }
}
