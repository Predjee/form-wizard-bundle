<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website;

use Sulu\Component\Webspace\Analyzer\RequestAnalyzer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardRuntime;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\FormPreviewAccess;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\PreviewPage;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\PreviewPageResolverInterface;

/**
 * Shows a form to an editor as visitors see it, also when it is not published. A signed link from the admin opens
 * it; finishing the preview stores and sends nothing.
 *
 * @internal
 */
#[Route(self::PATH . '{id}', name: 'fw_wizard_form_preview', methods: ['GET', 'POST'])]
final class FormPreviewController extends AbstractController
{
    public const string PATH = '/_wizard/form-preview/';

    public function __construct(
        private readonly WizardRuntime $wizardRuntime,
        private readonly FormPreviewAccess $access,
        #[Autowire(service: 'yiggle_form_wizard.uri_signer')]
        private readonly UriSigner $uriSigner,
        private readonly WizardFormRepositoryInterface $forms,
        private readonly FormLocale $locale,
        private readonly ?PreviewPageResolverInterface $pages = null,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $url = $this->generateUrl('fw_wizard_form_preview', [
            'id' => $id,
        ]);

        if ($request->query->has('fw_sig')) {
            if (! $this->uriSigner->checkRequest($request)) {
                throw $this->createNotFoundException();
            }
            $this->access->grant($request, $id);

            // Drops the signature from the address bar, so it is not shared or bookmarked.
            return $this->withPreviewHeaders($this->redirect($url, Response::HTTP_SEE_OTHER));
        }

        if (! $this->access->allows($request, $id)) {
            throw $this->createNotFoundException();
        }

        $form = $this->forms->findByUuid($id) ?? throw $this->createNotFoundException();

        // The preview route lies outside any webspace, so without this it follows the browser or admin locale (ADR 001).
        $request->setLocale($this->locale->of($form));

        return $this->locale->run($form, fn (): Response => $this->preview($request, $id, $url));
    }

    private function preview(Request $request, string $id, string $url): Response
    {
        $result = $this->wizardRuntime->run($request, $id, preview: true);
        if ($result->notFound) {
            throw $this->createNotFoundException();
        }

        if ($result->response) {
            return $this->withPreviewHeaders($result->response);
        }

        $parameters = [
            ...$result->viewData,
            'formAction' => $url,
        ];
        $response = new Response(null, $result->status);

        if ($request->headers->has('Turbo-Frame')) {
            return $this->withPreviewHeaders(
                $this->render('@YiggleFormWizard/submission/wizard/_widget.html.twig', $parameters, $response),
            );
        }

        $page = $this->pages?->resolve($request->getLocale());
        if (! $page instanceof PreviewPage) {
            return $this->withPreviewHeaders(
                $this->render('@YiggleFormWizard/submission/pages/form_preview.html.twig', $parameters, $response),
            );
        }

        // The preview route lies outside any webspace; the page template needs one for its navigation and links.
        $request->attributes->set(RequestAnalyzer::SULU_ATTRIBUTE, $page->suluAttributes);
        $request->attributes->set('webspace', $page->webspaceKey);

        return $this->withPreviewHeaders($this->render('@YiggleFormWizard/submission/pages/form_preview_page.html.twig', [
            ...$parameters,
            'previewTemplate' => $page->template,
        ], $response));
    }

    private function withPreviewHeaders(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
