<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Website;

use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\UserInterface\Controller\Website\ContentController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\UserInterface\Flow\WizardRuntime;
use Yiggle\Hive\Submission\UserInterface\Form\Flow\WizardFlowType;
use Yiggle\Hive\Submission\UserInterface\HttpCache\WizardPageCacheLifetime;
use Yiggle\Hive\Submission\UserInterface\WizardMount\HybridWizardMountResolver;

/**
 * Sulu page controller for pages that mount a wizard.
 *
 * @api class name and `indexAction` are referenced from host page templates (`<controller>`); the rest is internal
 *
 * @template T of DimensionContentInterface
 *
 * @extends ContentController<T>
 */
final class WizardContentController extends ContentController
{
    /**
     * @internal
     */
    public function __construct(
        private readonly WizardRuntime $wizardRuntime,
        private readonly HybridWizardMountResolver $mountResolver,
        private readonly RequestStack $requestStack,
        private readonly WizardPageCacheLifetime $cacheLifetime,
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
        if ($request->isMethod('POST') && $request->request->has('wizard_flow')) {
            $payload = $request->request->all('wizard_flow');
            $wizardId = $payload[WizardFlowType::WIZARD_ID_FIELD] ?? null;

            if (\is_string($wizardId) && $wizardId !== '') {
                $result = $this->wizardRuntime->run($request, $wizardId);

                if ($result->response) {
                    return $result->response;
                }

                if ($request->headers->has('Turbo-Frame')) {
                    return $this->render(
                        '@YiggleHive/submission/wizard/_widget.html.twig',
                        $result->viewData,
                        new Response(null, $result->status),
                    );
                }

                $request->attributes->set($this->attrKey($wizardId), $result->viewData);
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

        $params['wizard_views'] = [];

        $mounts = $this->mountResolver->resolve($params);
        if (! $mounts) {
            return $params;
        }

        $request = $this->requestStack->getCurrentRequest();
        if (! $request) {
            return $params;
        }

        $wizardViews = [];

        foreach ($mounts as $mount) {
            $uuid = $mount->wizardUuid;
            $key = $mount->key;
            $attrKey = $this->attrKey($uuid);

            if ($request->attributes->has($attrKey)) {
                $wizardViews[$key] = $request->attributes->get($attrKey);
            } else {
                $result = $this->wizardRuntime->run($request, $uuid);
                if ($result->notFound || $result->response) {
                    continue;
                }
                $wizardViews[$key] = $result->viewData;
            }

            $wizard = $wizardViews[$key]['wizard'] ?? null;
            if ($wizard instanceof WizardFormInterface) {
                $this->cacheLifetime->limitTo($wizard);
            }
        }

        $params['wizard_views'] = $wizardViews;

        return $params;
    }

    private function attrKey(string $wizardId): string
    {
        return '_fw_wizard_view_' . $wizardId;
    }
}
