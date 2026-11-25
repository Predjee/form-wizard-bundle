<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\UriSigner;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\PaymentLookup;

final class FakePaymentFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    private const string REFERENCE = 'fake_0123456789abcdef01234567';

    public function testUnsignedUrlIsNotFound(): void
    {
        $this->createSubmission();
        $this->expectOutputString('[error] Uncaught PHP Exception Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException: "" at FakePaymentController.php line 41' . PHP_EOL);
        $this->client->request('GET', '/_wizard/fake-payment/' . self::REFERENCE);

        self::assertResponseStatusCodeSame(404);
    }

    public function testSubmissionOfOtherProviderIsNotFound(): void
    {
        $this->createSubmission('test');
        $this->expectOutputString('[error] Uncaught PHP Exception Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException: "" at FakePaymentController.php line 41' . PHP_EOL);
        $this->client->request('GET', $this->checkoutUrl());

        self::assertResponseStatusCodeSame(404);
    }

    public function testCheckoutShowsOutcomeButtons(): void
    {
        $this->createSubmission();
        $this->client->request('GET', $this->checkoutUrl());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Test payment');
        self::assertSelectorExists('button[name="outcome"][value="paid"]');
        self::assertSelectorExists('button[name="outcome"][value="cancelled"]');
        self::assertSelectorExists('button[name="outcome"][value="failed"]');
    }

    #[DataProvider('outcomes')]
    public function testOutcomeUpdatesStatusAndRedirectsToSignedReturnUrl(string $button, PaymentStatus $expected): void
    {
        $this->createSubmission();
        $crawler = $this->client->request('GET', $this->checkoutUrl());
        $this->client->submit($crawler->selectButton($button)->form());

        self::assertResponseStatusCodeSame(303);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('http://localhost/test-wizard/fake-wizard?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertSame('fake-submission', $query['fw_submission'] ?? null);
        self::assertSame('fake-wizard', $query['fw_wizard_id'] ?? null);
        self::assertTrue($this->signer()->check($location));
        $this->em->clear();
        self::assertSame($expected, $this->payments()->findByProviderReference(self::REFERENCE)?->getStatus());
    }

    /**
     * @return iterable<string, array{string, PaymentStatus}>
     */
    public static function outcomes(): iterable
    {
        yield 'paid' => ['Paid', PaymentStatus::Completed];
        yield 'cancelled' => ['Cancelled', PaymentStatus::Cancelled];
        yield 'failed' => ['Failed', PaymentStatus::Failed];
    }

    private function createSubmission(string $provider = FakePaymentProvider::ALIAS): WizardSubmission
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('fake-wizard');
        $wizard->setTitle('Fake wizard');
        $submission = new WizardSubmission('fake-submission');
        $submission->setForm($wizard);
        $submission->setTotalAmountCents(1000);
        $submission->setStatus(SubmissionStatus::AwaitingPayment);
        $submission->setReturnUrl('http://localhost/test-wizard/fake-wizard');
        $this->em->persist(new SubmissionPayment($submission, 1000, 'EUR', $provider)->setProviderReference(self::REFERENCE));
        $this->em->persist($wizard);
        $this->em->persist($submission);
        $this->em->flush();

        return $submission;
    }

    private function checkoutUrl(): string
    {
        return $this->signer()->sign('http://localhost/_wizard/fake-payment/' . self::REFERENCE, new \DateInterval('PT1H'));
    }

    private function signer(): UriSigner
    {
        return new UriSigner('test', 'fw_sig');
    }
}
