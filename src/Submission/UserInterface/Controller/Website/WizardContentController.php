<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Website;

use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\UserInterface\Controller\Website\ContentController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardRuntime;
use Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache\WizardPageCachePolicy;
use Yiggle\FormWizardBundle\Submission\UserInterface\WizardMount\HybridWizardMountResolver;

/**
 * Sulu page controller for pages that mount a wizard.
 *
 * @api class name and `indexAction` are referenced from host page templates (`<controller>`); the rest is internal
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
        private readonly WizardPageCachePolicy $cachePolicy,
    ) {
    }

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
            $wizardId = $payload['_wizard_id'] ?? null;

            if (\is_string($wizardId) && $wizardId !== '') {
                $result = $this->wizardRuntime->run($request, $wizardId);

                if ($result->response) {
                    return $this->cachePolicy->makePrivate($result->response);
                }

                if ($request->headers->has('Turbo-Frame')) {
                    return $this->cachePolicy->makePrivate($this->render(
                        '@YiggleFormWizard/submission/wizard/_widget.html.twig',
                        $result->viewData,
                        new Response(null, $result->status),
                    ));
                }

                $request->attributes->set($this->attrKey($wizardId), $result->viewData);
            }
        }

        return parent::indexAction($request, $object, $view, $preview, $partial);
    }

    /**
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
                $this->cachePolicy->mounted($request, $wizard, $wizardViews[$key]);
            }
        }

        $params['wizard_views'] = $wizardViews;

        return $params;
    }

    #[\Override]
    protected function enhanceSuluCacheLifeTime(Response $response): void
    {
        parent::enhanceSuluCacheLifeTime($response);

        $request = $this->requestStack->getCurrentRequest();
        if ($request && $this->cachePolicy->isPrivate($request)) {
            $this->cachePolicy->makePrivate($response);
        }
    }

    private function attrKey(string $wizardId): string
    {
        return '_fw_wizard_view_' . $wizardId;
    }
}
