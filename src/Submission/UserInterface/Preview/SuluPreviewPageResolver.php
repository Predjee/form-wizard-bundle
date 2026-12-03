<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Preview;

use Sulu\Bundle\AdminBundle\Exception\MetadataNotFoundException;
use Sulu\Bundle\AdminBundle\Exception\MetadataProviderNotFoundException;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzer;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * Picks the webspace of the form's language and renders the preview in the configured template or, without one, in
 * the default page template of that webspace. It never looks up pages, so the result does not depend on where the
 * form is placed. It is the only class that builds Sulu's request context itself (see "Sulu internals we rely on" in
 * docs/developer/architecture.md).
 *
 * @internal
 */
final readonly class SuluPreviewPageResolver implements PreviewPageResolverInterface
{
    private const string PAGE_TYPE = 'page';

    public function __construct(
        #[Autowire(service: 'sulu_core.webspace.webspace_manager')]
        private WebspaceManagerInterface $webspaces,
        #[Autowire(service: 'sulu_admin.metadata_provider_registry')]
        private MetadataProviderRegistry $metadata,
        private Environment $twig,
        #[Autowire(param: 'yiggle_form_wizard.preview.template')]
        private ?string $template,
        #[Autowire(param: 'kernel.environment')]
        private string $environment,
    ) {
    }

    #[\Override]
    public function resolve(string $locale): ?PreviewPage
    {
        $webspace = $this->webspaceFor($locale);
        if (! $webspace instanceof Webspace) {
            return null;
        }

        $template = $this->template ?? $this->defaultTemplate($webspace, $locale);
        if ($template === null) {
            return null;
        }

        $portalInformation = $this->webspaces
            ->findPortalInformationsByWebspaceKeyAndLocale($webspace->getKey(), $locale, $this->environment);
        $portalInformation = $portalInformation === [] ? null : reset($portalInformation);

        // The preview route lies outside any webspace; the page template needs one for its navigation and links.
        $suluAttributes = new RequestAttributes([
            'webspace' => $webspace,
            'locale' => $locale,
            'localization' => $webspace->getLocalization($locale),
            'portal' => $portalInformation?->getPortal(),
            'portalUrl' => $portalInformation?->getUrl(),
            'resourceLocatorPrefix' => $portalInformation?->getPrefix(),
            'portalInformation' => $portalInformation,
        ]);

        return new PreviewPage($template, [
            RequestAnalyzer::SULU_ATTRIBUTE => $suluAttributes,
            'webspace' => $webspace->getKey(),
        ]);
    }

    private function webspaceFor(string $locale): ?Webspace
    {
        $first = null;
        foreach ($this->webspaces->getWebspaceCollection()->getWebspaces() as $webspace) {
            $first ??= $webspace;
            if ($webspace->getLocalization($locale) !== null) {
                return $webspace;
            }
        }

        return $first;
    }

    private function defaultTemplate(Webspace $webspace, string $locale): ?string
    {
        $key = $webspace->getDefaultTemplate(self::PAGE_TYPE);
        if (! \is_string($key)) {
            return null;
        }

        try {
            $metadata = $this->metadata->getMetadataProvider('form')->getMetadata(self::PAGE_TYPE, $locale, []);
        } catch (MetadataNotFoundException | MetadataProviderNotFoundException) {
            return null;
        }

        $view = $metadata instanceof TypedFormMetadata
            ? ($metadata->getForms()[$key] ?? null)?->getTemplate()?->getView()
            : null;

        if ($view === null || $view === '') {
            return null;
        }

        $template = $view . '.html.twig';

        return $this->twig->getLoader()->exists($template) ? $template : null;
    }
}
