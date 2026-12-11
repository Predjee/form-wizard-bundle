<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class SubmissionFlowHardeningFunctionalTest extends FunctionalTestCase
{
    private const string EDITOR_HTML = '<p><strong>Safe formatting</strong><a href="https://example.test/info">Safe link</a></p><script>alert(1)</script><iframe src="https://evil.test"></iframe><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">Unsafe link</a>';

    #[DataProvider('unpublishedRequests')]
    public function testUnpublishedWizardIsNotAccessible(string $method, string $path): void
    {
        $hiveForm = $this->createWizard();
        $hiveForm->unpublish();
        $this->em->flush();
        $this->em->refresh($hiveForm);
        self::assertFalse($hiveForm->isPublished());
        $this->client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);
        try {
            $this->client->request($method, $path, [
                'hive_flow' => [
                    'contact' => [
                        'name' => 'Ada',
                    ],
                ],
            ]);
        } finally {
            self::assertSame(0, $this->em->getRepository(Submission::class)->count([]));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unpublishedRequests(): iterable
    {
        yield 'form GET' => ['GET', '/_hive/form/hardened'];
        yield 'form POST' => ['POST', '/_hive/form/hardened'];
        yield 'receipt POST' => ['POST', '/_hive/receipt-preview/hardened'];
    }

    public function testPublishedReceiptPreviewIsAccessible(): void
    {
        $this->createWizard();
        $this->client->request('POST', '/_hive/receipt-preview/hardened');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-stream');
        self::assertSelectorExists('turbo-stream[target="hive-receipt-announcer"]');
    }

    public function testPublishedWizardSanitizesInstructionsAndSuccessText(): void
    {
        $hiveForm = $this->createWizard();
        self::assertTrue($hiveForm->isPublished());
        $crawler = $this->client->request('GET', '/_hive/form/hardened');
        self::assertResponseIsSuccessful();
        $this->assertSafeHtml($crawler);

        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[contact][name]' => '<img src=x onerror=alert(4)>',
        ]));
        self::assertResponseRedirects('http://localhost/_hive/form/hardened');
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        $this->assertSafeHtml($crawler);
    }

    #[DataProvider('emailAudiences')]
    public function testEmailEditorHtmlIsSanitizedAndSubmissionValuesAreEscaped(bool $admin): void
    {
        $hiveForm = $this->createWizard();
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withMailTextAdmin(self::EDITOR_HTML));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withMailTextCustomer(self::EDITOR_HTML));
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $html = $twig->render('@YiggleHive/notification/mail/form_mail.html.twig', [
            'hiveForm' => $hiveForm,
            'introText' => $admin ? $hiveForm->getMailSettings()->getMailTextAdmin() : $hiveForm->getMailSettings()->getMailTextCustomer(),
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
        $hiveForm = $this->createWizard();
        $submission = new Submission($hiveForm, 'submission');
        $this->em->persist($submission);
        $this->em->flush();
        $url = new UriSigner('test', 'hive_sig')->sign('http://localhost/_hive/form/hardened?hive_submission=submission&hive_form_id=hardened', time() - 1);
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.hive-success');
        self::assertSelectorExists('button[name$="[finish]"]');
        $this->em->refresh($submission);
        self::assertSame(\Yiggle\Hive\Submission\Domain\Model\SubmissionStatus::Submitted, $submission->getStatus());
    }

    private function assertSafeHtml(Crawler $crawler): void
    {
        self::assertSame('Safe formatting', $crawler->filter('strong')->text());
        self::assertCount(1, $crawler->filter('a[href="https://example.test/info"]'));
        self::assertCount(0, $crawler->filter('script, iframe, [onerror], a[href^="javascript:"]'));
    }

    private function createWizard(): Form
    {
        $this->client->disableReboot();
        $hiveForm = new Form('hardened');
        $hiveForm->rename('Hardened wizard');
        $hiveForm->changeCompletionMessages($hiveForm->getCompletionMessages()->withSuccessText(self::EDITOR_HTML));
        $step = new Step('contact');
        $step->retitle('Contact');
        $step->instruct(self::EDITOR_HTML);
        $hiveForm->addStep($step);
        $field = new Field('name');
        $field->rename('name');
        $field->relabel('Name');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field, 'contact-name'));
        $this->em->persist($field);
        $this->em->persist($hiveForm);
        $this->em->flush();

        return $hiveForm;
    }
}
