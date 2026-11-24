<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Payment\Fake\FakePaymentProvider;

final class FakePaymentProviderTest extends TestCase
{
    private UriSigner $signer;

    protected function setUp(): void
    {
        $this->signer = new UriSigner('test', 'fw_sig');
    }

    public function testFreeSubmissionStartsNoPayment(): void
    {
        $submission = new WizardSubmission('free');
        $submission->setTotalAmountCents(0);

        self::assertNull($this->provider()->startPayment($submission));
        self::assertNull($submission->getPaymentReference());
        self::assertNull($submission->getProvider());
    }

    public function testStartPaymentReturnsSignedCheckoutUrl(): void
    {
        $submission = new WizardSubmission('paid');
        $submission->setTotalAmountCents(1000);

        $url = $this->provider()->startPayment($submission);

        $reference = (string) $submission->getPaymentReference();
        self::assertMatchesRegularExpression('/^fake_[0-9a-f]{24}$/', $reference);
        self::assertSame(FakePaymentProvider::ALIAS, $submission->getProvider());
        self::assertNotNull($url);
        self::assertStringStartsWith('http://localhost/_wizard/fake-payment/' . $reference, $url);
        self::assertTrue($this->signer->checkRequest(Request::create($url)));
    }

    public function testUnknownTransactionIsOpen(): void
    {
        self::assertSame(PaymentStatus::Open, $this->provider()->fetchStatus('fake_unknown'));
    }

    public function testChosenOutcomeIsReturnedAsStatus(): void
    {
        $provider = $this->provider();
        $provider->choose('fake_a', PaymentStatus::Completed);
        $provider->choose('fake_b', PaymentStatus::Failed);

        self::assertSame(PaymentStatus::Completed, $provider->fetchStatus('fake_a'));
        self::assertSame(PaymentStatus::Failed, $provider->fetchStatus('fake_b'));
    }

    private function provider(): FakePaymentProvider
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(
            static fn (string $name, array $parameters): string => 'http://localhost/_wizard/fake-payment/' . $parameters['reference'],
        );

        return new FakePaymentProvider($urlGenerator, $this->signer, new ArrayAdapter());
    }
}
