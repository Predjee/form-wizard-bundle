<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\Preview;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TemplateMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\TypedFormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderInterface;
use Sulu\Bundle\AdminBundle\Metadata\MetadataProviderRegistry;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Sulu\Component\Webspace\Analyzer\RequestAnalyzer;
use Sulu\Component\Webspace\Manager\WebspaceCollection;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\Webspace;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Yiggle\FormWizardBundle\Submission\UserInterface\Preview\SuluPreviewPageResolver;

final class SuluPreviewPageResolverTest extends TestCase
{
    public function testUsesTheDefaultPageTemplateOfTheWebspaceOfTheFormsLanguage(): void
    {
        $page = $this->resolver(['pages/default.html.twig'])->resolve('nl');

        self::assertNotNull($page);
        self::assertSame('pages/default.html.twig', $page->template);
        self::assertSame('dutch', $page->requestAttributes['webspace']);
        $suluAttributes = $page->requestAttributes[RequestAnalyzer::SULU_ATTRIBUTE];
        self::assertInstanceOf(RequestAttributes::class, $suluAttributes);
        self::assertSame('nl', $suluAttributes->getAttribute('locale'));
        self::assertSame('dutch', $suluAttributes->getAttribute('webspace')?->getKey());
    }

    public function testConfiguredTemplateWins(): void
    {
        $page = $this->resolver([], 'pages/preview.html.twig')->resolve('en');

        self::assertNotNull($page);
        self::assertSame('pages/preview.html.twig', $page->template);
        self::assertSame('english', $page->requestAttributes['webspace']);
    }

    public function testLanguageOfNoWebspaceUsesTheFirstWebspace(): void
    {
        $page = $this->resolver(['pages/default.html.twig'])->resolve('de');

        self::assertSame('english', $page?->requestAttributes['webspace']);
    }

    public function testDefaultTemplateMissingInTwigGivesNoPage(): void
    {
        self::assertNull($this->resolver([])->resolve('en'));
    }

    public function testNoWebspaceGivesNoPage(): void
    {
        self::assertNull($this->resolver(['pages/default.html.twig'], webspaces: [])->resolve('en'));
    }

    /**
     * @param list<string> $twigTemplates
     * @param array<string, Webspace>|null $webspaces
     */
    private function resolver(array $twigTemplates, ?string $template = null, ?array $webspaces = null): SuluPreviewPageResolver
    {
        $manager = $this->createStub(WebspaceManagerInterface::class);
        $manager->method('getWebspaceCollection')->willReturn(new WebspaceCollection($webspaces ?? [
            'english' => self::webspace('english', 'en'),
            'dutch' => self::webspace('dutch', 'nl'),
        ]));
        $manager->method('findPortalInformationsByWebspaceKeyAndLocale')->willReturn([]);

        $form = new FormMetadata();
        $form->setKey('default');
        $form->setTemplate(new TemplateMetadata(view: 'pages/default'));
        $forms = new TypedFormMetadata();
        $forms->addForm('default', $form);
        $provider = $this->createStub(MetadataProviderInterface::class);
        $provider->method('getMetadata')->willReturn($forms);

        return new SuluPreviewPageResolver(
            $manager,
            new MetadataProviderRegistry(new ServiceLocator([
                'form' => static fn (): MetadataProviderInterface => $provider,
            ])),
            new Environment(new ArrayLoader(array_fill_keys($twigTemplates, ''))),
            $template,
            'test',
        );
    }

    private static function webspace(string $key, string $locale): Webspace
    {
        $webspace = new Webspace();
        $webspace->setKey($key);
        $webspace->addLocalization(new Localization($locale));
        $webspace->addDefaultTemplate('page', 'default');

        return $webspace;
    }
}
