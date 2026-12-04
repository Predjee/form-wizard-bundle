<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class WizardHardeningFunctionalTest extends FunctionalTestCase
{
    private const string EDITOR_HTML = '<p><strong>Safe formatting</strong><a href="https://example.test/info">Safe link</a></p><script>alert(1)</script><iframe src="https://evil.test"></iframe><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">Unsafe link</a>';

    #[DataProvider('unpublishedRequests')]
    public function testUnpublishedWizardIsNotAccessible(string $method, string $path): void
    {
        $wizard = $this->createWizard();
        $wizard->setPublished(false);
        $this->em->flush();
        $this->em->refresh($wizard);
        self::assertFalse($wizard->isPublished());
        $this->client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);
        try {
            $this->client->request($method, $path, [
                'wizard_flow' => [
                    'contact' => [
                        'name' => 'Ada',
                    ],
                ],
            ]);
        } finally {
            self::assertSame(0, $this->em->getRepository(WizardSubmission::class)->count([]));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unpublishedRequests(): iterable
    {
        yield 'form GET' => ['GET', '/_wizard/hardened'];
        yield 'form POST' => ['POST', '/_wizard/hardened'];
        yield 'receipt POST' => ['POST', '/_wizard/preview/hardened'];
    }

    public function testPublishedReceiptPreviewIsAccessible(): void
    {
        $this->createWizard();
        $this->client->request('POST', '/_wizard/preview/hardened');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-stream');
        self::assertSelectorExists('turbo-stream[target="wizard-receipt-announcer"]');
    }

    public function testPublishedWizardSanitizesInstructionsAndSuccessText(): void
    {
        $wizard = $this->createWizard();
        self::assertTrue($wizard->isPublished());
        $crawler = $this->client->request('GET', '/_wizard/hardened');
        self::assertResponseIsSuccessful();
        $this->assertSafeHtml($crawler);

        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[contact][name]' => '<img src=x onerror=alert(4)>',
        ]));
        self::assertResponseRedirects('http://localhost/_wizard/hardened');
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $this->assertSafeHtml($crawler);
    }

    #[DataProvider('emailAudiences')]
    public function testEmailEditorHtmlIsSanitizedAndSubmissionValuesAreEscaped(bool $admin): void
    {
        $wizard = $this->createWizard();
        $wizard->setMailSettings($wizard->getMailSettings()->withMailTextAdmin(self::EDITOR_HTML));
        $wizard->setMailSettings($wizard->getMailSettings()->withMailTextCustomer(self::EDITOR_HTML));
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $html = $twig->render('@YiggleFormWizard/mail/emails/wizard_mail.html.twig', [
            'wizard' => $wizard,
            'introText' => $admin ? $wizard->getMailSettings()->getMailTextAdmin() : $wizard->getMailSettings()->getMailTextCustomer(),
            'fields' => [[
                'label' => '<script>label</script>',
                'value' => '<img src=x onerror=alert(5)>',
                'width' => 12,
            ]],
            'showData' => true,
        ]);
        $crawler = new Crawler($html);
        $this->assertSafeHtml($crawler);
        self::assertStringContainsString('&lt;script&gt;label&lt;/script&gt;', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(5)&gt;', $html);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function emailAudiences(): iterable
    {
        yield 'admin' => [true];
        yield 'customer' => [false];
    }

    public function testExpiredReturnUrlDoesNotShowCompletionOrUpdateSubmission(): void
    {
        $wizard = $this->createWizard();
        $submission = new WizardSubmission('submission');
        $submission->setForm($wizard);
        $this->em->persist($submission);
        $this->em->flush();
        $url = new UriSigner('test', 'fw_sig')->sign('http://localhost/_wizard/hardened?fw_submission=submission&fw_wizard_id=hardened', time() - 1);
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.yw-success');
        self::assertSelectorExists('button[name$="[finish]"]');
        $this->em->refresh($submission);
        self::assertSame(\Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus::Submitted, $submission->getStatus());
    }

    private function assertSafeHtml(Crawler $crawler): void
    {
        self::assertSame('Safe formatting', $crawler->filter('strong')->text());
        self::assertCount(1, $crawler->filter('a[href="https://example.test/info"]'));
        self::assertCount(0, $crawler->filter('script, iframe, [onerror], a[href^="javascript:"]'));
    }

    private function createWizard(): WizardForm
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('hardened');
        $wizard->setTitle('Hardened wizard');
        $wizard->setCompletionMessages($wizard->getCompletionMessages()->withSuccessText(self::EDITOR_HTML));
        $step = new WizardStep('contact');
        $step->setTitle('Contact');
        $step->setStepInstruction(self::EDITOR_HTML);
        $wizard->addStep($step);
        $field = new WizardField('name');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, 'contact-name'));
        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();

        return $wizard;
    }
}
