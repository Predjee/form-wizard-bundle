<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Twig;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;
use Yiggle\Hive\Submission\UserInterface\Flow\SubmissionFlow;

/**
 * Renders a wizard anywhere in Twig, outside Sulu content. The form posts to `/_hive/form/{id}` inside its
 * Turbo frame, so the page that embeds it needs no controller code.
 *
 * @internal
 */
final readonly class HiveFormRenderer implements RuntimeExtensionInterface
{
    public function __construct(
        private SubmissionFlow $runtime,
        private RequestStack $requestStack,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
    ) {
    }

    public function render(string $id): string
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return '';
        }

        $result = $this->runtime->run($request, $id);
        if ($result->notFound || $result->response !== null) {
            return '';
        }

        return $this->twig->render('@YiggleHive/submission/flow/_widget.html.twig', [
            ...$result->viewData,
            'formAction' => $this->urls->generate('hive_form', [
                'id' => $id,
            ]),
        ]);
    }
}
