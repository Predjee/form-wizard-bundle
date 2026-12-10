<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Website;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Shared\Application\Url\SubmissionFlowQuery;
use Yiggle\Hive\Submission\UserInterface\Flow\SubmissionFlow;
use Yiggle\Hive\Submission\UserInterface\Preview\FormPreviewAccess;
use Yiggle\Hive\Submission\UserInterface\Preview\PreviewPage;
use Yiggle\Hive\Submission\UserInterface\Preview\PreviewPageResolverInterface;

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
        private readonly SubmissionFlow $wizardRuntime,
        private readonly FormPreviewAccess $access,
        #[Autowire(service: 'yiggle_hive.uri_signer')]
        private readonly UriSigner $uriSigner,
        private readonly FormRepositoryInterface $forms,
        private readonly FormLocale $locale,
        private readonly ?PreviewPageResolverInterface $pages = null,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $url = $this->generateUrl('fw_wizard_form_preview', [
            'id' => $id,
        ]);

        if ($request->query->has(SubmissionFlowQuery::SIGNATURE)) {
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

        // The preview route lies outside any webspace, so without this it follows the browser or admin locale.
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
                $this->render('@YiggleHive/submission/wizard/_widget.html.twig', $parameters, $response),
            );
        }

        $page = $this->pages?->resolve($request->getLocale());
        if (! $page instanceof PreviewPage) {
            return $this->withPreviewHeaders(
                $this->render('@YiggleHive/submission/pages/form_preview.html.twig', $parameters, $response),
            );
        }

        $request->attributes->add($page->requestAttributes);

        return $this->withPreviewHeaders($this->render('@YiggleHive/submission/pages/form_preview_page.html.twig', [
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
