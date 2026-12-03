<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class FormPreviewFunctionalTest extends FunctionalTestCase
{
    private const string PATH = '/_wizard/form-preview/preview-form';

    /**
     * @return iterable<string, array{\Closure(UriSigner): string, bool}>
     */
    public static function refusedUrls(): iterable
    {
        yield 'unsigned' => [
            static fn (): string => self::PATH,
            false,
        ];
        yield 'tampered' => [
            static fn (UriSigner $signer): string => $signer->sign('http://localhost' . self::PATH, time() + 300) . 'x',
            false,
        ];
        yield 'expired' => [
            static fn (UriSigner $signer): string => $signer->sign('http://localhost' . self::PATH, time() - 1),
            false,
        ];
        yield 'granted for another form' => [
            static fn (): string => '/_wizard/form-preview/other-form',
            true,
        ];
    }

    /**
     * @param \Closure(UriSigner): string $url
     */
    #[DataProvider('refusedUrls')]
    public function testPreviewIsNotFoundWithoutAValidLink(\Closure $url, bool $previewOpened): void
    {
        $this->createWizard();
        if ($previewOpened) {
            $this->openPreview();
        }
        $this->client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);
        $this->client->request('GET', $url($this->signer()));
    }

    public function testAdminLinkOpensTheUnpublishedFormAsPreview(): void
    {
        $this->createWizard();

        $this->client->request('GET', '/admin/api/fw/forms/preview-form/preview-link');
        self::assertResponseIsSuccessful();
        $url = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR)['url'];
        self::assertIsString($url);
        self::assertStringContainsString(self::PATH . '?', $url);

        $this->client->request('GET', $url);
        self::assertResponseRedirects(self::PATH, 303);

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertCount(1, $crawler->filter('.yw-preview-banner'));
        self::assertGreaterThan(0, $crawler->filter('[name="wizard_flow[contact][email]"]')->count());
    }

    public function testFinishingThePreviewStoresAndSendsNothing(): void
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

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.yw-preview-banner'));
        self::assertCount(0, $crawler->filter('button[name$="[finish]"]'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function formLocales(): iterable
    {
        yield 'English form, Dutch browser' => ['en', 'nl', 'Preview'];
        yield 'Dutch form, English browser' => ['nl', 'en', 'Voorbeeld'];
    }

    #[DataProvider('formLocales')]
    public function testPreviewUsesTheFormsLanguage(string $formLocale, string $browserLocale, string $label): void
    {
        $this->createWizard($formLocale);
        $this->openPreview();

        $crawler = $this->client->request('GET', self::PATH, server: [
            'HTTP_ACCEPT_LANGUAGE' => $browserLocale,
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame($formLocale, $crawler->filter('html')->attr('lang'));
        self::assertSame($label, $crawler->filter('.yw-preview-banner strong')->text());
    }

    private function openPreview(): void
    {
        $this->client->request('GET', $this->signer()->sign('http://localhost' . self::PATH, time() + 300));
        self::assertResponseRedirects(self::PATH, 303);
    }

    private function signer(): UriSigner
    {
        $signer = static::getContainer()->get('yiggle_form_wizard.uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);

        return $signer;
    }

    private function createWizard(?string $locale = null): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('preview-form');
        $wizard->setTitle('Preview wizard');
        $wizard->setLocale($locale);
        $wizard->setPublished(false);
        $wizard->setMailSettings($wizard->getMailSettings()->withFromEmail('office@example.test'));
        $step = new WizardStep('contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);

        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setLabel('Email');
        $field->setType('email');
        $field->setConfig([
            'required' => true,
        ]);
        $step->addStepField(new WizardStepField($step, $field, 'contact-email'));
        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
