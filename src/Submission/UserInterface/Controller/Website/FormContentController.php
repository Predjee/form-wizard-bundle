<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Website;

use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\UserInterface\Controller\Website\ContentController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\UserInterface\Flow\SubmissionFlow;
use Yiggle\Hive\Submission\UserInterface\Form\Flow\SubmissionFlowType;
use Yiggle\Hive\Submission\UserInterface\FormMount\HybridFormMountResolver;
use Yiggle\Hive\Submission\UserInterface\HttpCache\FormPageCacheLifetime;

/**
 * Sulu page controller for pages that mount a wizard.
 *
 * @api class name and `indexAction` are referenced from host page templates (`<controller>`); the rest is internal
 *
 * @template T of DimensionContentInterface
 *
 * @extends ContentController<T>
 */
final class FormContentController extends ContentController
{
    /**
     * @internal
     */
    public function __construct(
        private readonly SubmissionFlow $submissionFlow,
        private readonly HybridFormMountResolver $mountResolver,
        private readonly RequestStack $requestStack,
        private readonly FormPageCacheLifetime $cacheLifetime,
    ) {
    }

    /**
     * @param T $object
     */
    #[\Override]
    public function indexAction(
        Request $request,
        DimensionContentInterface $object,
        string $view,
        bool $preview = false,
        bool $partial = false,
    ): Response {
        if ($request->isMethod('POST') && $request->request->has('hive_flow')) {
            $payload = $request->request->all('hive_flow');
            $formId = $payload[SubmissionFlowType::FORM_ID_FIELD] ?? null;

            if (\is_string($formId) && $formId !== '') {
                $result = $this->submissionFlow->run($request, $formId);

                if ($result->response) {
                    return $result->response;
                }

                if ($request->headers->has('Turbo-Frame')) {
                    return $this->render(
                        '@YiggleHive/submission/flow/_widget.html.twig',
                        $result->viewData,
                        new Response(null, $result->status),
                    );
                }

                $request->attributes->set($this->attrKey($formId), $result->viewData);
            }
        }

        return parent::indexAction($request, $object, $view, $preview, $partial);
    }

    /**
     * @param T $object
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveSuluParameters(DimensionContentInterface $object, string $webspaceKey, bool $normalize): array
    {
        $params = parent::resolveSuluParameters($object, $webspaceKey, $normalize);

        $params['hive_form_views'] = [];

        $mounts = $this->mountResolver->resolve($params);
        if (! $mounts) {
            return $params;
        }

        $request = $this->requestStack->getCurrentRequest();
        if (! $request) {
            return $params;
        }

        $formViews = [];

        foreach ($mounts as $mount) {
            $uuid = $mount->formUuid;
            $key = $mount->key;
            $attrKey = $this->attrKey($uuid);

            if ($request->attributes->has($attrKey)) {
                $formViews[$key] = $request->attributes->get($attrKey);
            } else {
                $result = $this->submissionFlow->run($request, $uuid);
                if ($result->notFound || $result->response) {
                    continue;
                }
                $formViews[$key] = $result->viewData;
            }

            $form = $formViews[$key]['hiveForm'] ?? null;
            if ($form instanceof FormInterface) {
                $this->cacheLifetime->limitTo($form);
            }
        }

        $params['hive_form_views'] = $formViews;

        return $params;
    }

    private function attrKey(string $formId): string
    {
        return '_hive_form_view_' . $formId;
    }
}
