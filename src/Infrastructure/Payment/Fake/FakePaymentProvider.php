<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Payment\Fake;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

/**
 * Payment provider for local development and CI: a page with "Paid", "Cancelled" and "Failed" buttons
 * replaces the checkout, and the choice runs through the normal webhook processing. Only registered when
 * `yiggle_form_wizard.payment.fake.enabled` is on (by default in debug mode).
 *
 * @internal
 */
final readonly class FakePaymentProvider implements PaymentProviderInterface
{
    public const string ALIAS = 'fake';

    public const array OUTCOMES = [
        'paid' => PaymentStatus::Completed,
        'cancelled' => PaymentStatus::Cancelled,
        'failed' => PaymentStatus::Failed,
    ];

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private UriSigner $uriSigner,
        private CacheItemPoolInterface $statuses,
    ) {
    }

    #[\Override]
    public function getAlias(): string
    {
        return self::ALIAS;
    }

    #[\Override]
    public function isEnabled(): bool
    {
        return true;
    }

    #[\Override]
    public function startPayment(WizardSubmissionInterface $submission): ?string
    {
        if (($submission->getTotalAmountCents() ?? 0) <= 0) {
            return null;
        }

        $reference = 'fake_' . bin2hex(random_bytes(12));
        $submission->setPaymentReference($reference);
        $submission->setProvider(self::ALIAS);

        return $this->uriSigner->sign(
            $this->urlGenerator->generate('fw_fake_payment', [
                'reference' => $reference,
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            new \DateInterval('PT24H'),
        );
    }

    #[\Override]
    public function fetchStatus(string $transactionId): PaymentStatus
    {
        $item = $this->statuses->getItem($this->key($transactionId));
        $status = $item->isHit() ? $item->get() : null;

        return \is_string($status) ? (PaymentStatus::tryFrom($status) ?? PaymentStatus::Open) : PaymentStatus::Open;
    }

    public function choose(string $transactionId, PaymentStatus $status): void
    {
        $item = $this->statuses->getItem($this->key($transactionId));
        $item->set($status->value);
        $item->expiresAfter(86_400);
        $this->statuses->save($item);
    }

    private function key(string $transactionId): string
    {
        return 'yiggle_form_wizard.fake_payment.' . hash('xxh128', $transactionId);
    }
}
