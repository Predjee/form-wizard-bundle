<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Payment\Infrastructure\Fake;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\Submission;

final class FakePaymentProviderTest extends TestCase
{
    private UriSigner $signer;

    protected function setUp(): void
    {
        $this->signer = new UriSigner('test', 'hive_sig');
    }

    public function testFreeSubmissionStartsNoPayment(): void
    {
        $payment = new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 'free'), 0, 'EUR', FakePaymentProvider::ALIAS);

        self::assertNull($this->provider()->startPayment($payment));
        self::assertNull($payment->getProviderReference());
    }

    public function testStartPaymentReturnsSignedCheckoutUrl(): void
    {
        $payment = new SubmissionPayment(new Submission(new \Yiggle\Hive\Form\Domain\Model\Form(), 'paid'), 1000, 'EUR', FakePaymentProvider::ALIAS);

        $url = $this->provider()->startPayment($payment);

        $reference = (string) $payment->getProviderReference();
        self::assertMatchesRegularExpression('/^fake_[0-9a-f]{24}$/', $reference);
        self::assertNotNull($url);
        self::assertStringStartsWith('http://localhost/_hive/fake-payment/' . $reference, $url);
        self::assertTrue($this->signer->checkRequest(Request::create($url)));
    }

    public function testUnknownTransactionIsOpen(): void
    {
        self::assertSame(PaymentStatus::Open, $this->provider()->fetchPayment('fake_unknown')->status);
    }

    public function testChosenOutcomeIsReturnedAsStatus(): void
    {
        $provider = $this->provider();
        $provider->choose('fake_a', PaymentStatus::Completed);
        $provider->choose('fake_b', PaymentStatus::Failed);

        self::assertSame(PaymentStatus::Completed, $provider->fetchPayment('fake_a')->status);
        self::assertSame(PaymentStatus::Failed, $provider->fetchPayment('fake_b')->status);
    }

    private function provider(): FakePaymentProvider
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(
            static fn (string $name, array $parameters): string => 'http://localhost/_hive/fake-payment/' . $parameters['reference'],
        );

        return new FakePaymentProvider($urlGenerator, $this->signer, new ArrayAdapter());
    }
}
