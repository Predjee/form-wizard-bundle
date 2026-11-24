<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Yiggle\FormWizardBundle\Domain\Entity\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Contract\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;
use Yiggle\FormWizardBundle\Infrastructure\Commerce\Payment\Attribute\AsPaymentProvider;

#[AsPaymentProvider(alias: '<?= $alias ?>')]
final class <?= $class_name ?> implements PaymentProviderInterface
{
    public function getAlias(): string
    {
        return '<?= $alias ?>';
    }

    public function isEnabled(): bool
    {
        return true;
    }

    /**
     * Create the payment and return the checkout URL. Store the provider's payment id with
     * $payment->setProviderReference(): the webhook looks the payment up by that reference.
     * $payment->getSubmission() gives the submission, for a description or metadata.
     */
    public function startPayment(SubmissionPayment $payment): ?string
    {
        $amountInCents = $payment->getAmountCents();
        $currency = $payment->getCurrency();

        throw new \LogicException(sprintf('Create a payment of %d cents in %s and return its checkout URL.', $amountInCents, $currency));
    }

    /**
     * Fetch the current status from the provider. Throw on API errors: the webhook then answers
     * 500 and the provider retries, instead of a paid submission being marked as failed.
     */
    public function fetchStatus(string $transactionId): PaymentStatus
    {
        throw new \LogicException(sprintf('Fetch the status of payment "%s".', $transactionId));
    }
}
