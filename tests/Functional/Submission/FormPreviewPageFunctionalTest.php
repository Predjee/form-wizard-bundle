<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Kernel\PreviewPageTestKernel;

final class FormPreviewPageFunctionalTest extends FunctionalTestCase
{
    use OpensFormPreview;

    public function testPreviewRendersInsideTheWebsitePage(): void
    {
        $this->createWizard('nl');
        $this->openPreview();

        $crawler = $this->client->request('GET', self::PATH);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertSame('nl', $crawler->filter('html')->attr('lang'));
        self::assertSame('example', $crawler->filter('body')->attr('data-webspace'));
        self::assertCount(1, $crawler->filter('header.site-header'));
        self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertCount(1, $crawler->filter('link[href$="yiggle/form-wizard-bundle/form_wizard.css"]'));
        self::assertCount(1, $crawler->filter('script[type="importmap"]'));
        self::assertCount(1, $crawler->filter('main .yw-preview-banner'));
        self::assertCount(1, $crawler->filter('main turbo-frame[id="wizard-frame-preview-form"]'));
        self::assertGreaterThan(0, $crawler->filter('[name="wizard_flow[contact][email]"]')->count());
    }

    public function testFinishingThePreviewInsideThePageStoresAndSendsNothing(): void
    {
        $this->createWizard();
        $this->openPreview();

        $crawler = $this->client->request('GET', self::PATH);
        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        $values['wizard_flow']['contact']['email'] = 'ada@example.test';
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects('http://localhost' . self::PATH, 303);
        self::assertEmailCount(0);
        self::assertCount(0, $this->em->getRepository(WizardSubmission::class)->findAll());
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return PreviewPageTestKernel::class;
    }
}
