<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Twig;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardRuntime;

/**
 * Renders a wizard anywhere in Twig, outside Sulu content. The form posts to `/_wizard/{id}` inside its
 * Turbo frame, so the page that embeds it needs no controller code.
 *
 * @internal
 */
final readonly class FormWizardRenderer implements RuntimeExtensionInterface
{
    public function __construct(
        private WizardRuntime $runtime,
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

        return $this->twig->render('@YiggleFormWizard/submission/wizard/_widget.html.twig', [
            ...$result->viewData,
            'formAction' => $this->urls->generate('fw_wizard', [
                'id' => $id,
            ]),
        ]);
    }
}
