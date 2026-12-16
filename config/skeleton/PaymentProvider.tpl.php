<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Yiggle\Hive\Payment\Application\AsPaymentProvider;
use Yiggle\Hive\Payment\Application\PaymentProviderInterface;
use Yiggle\Hive\Payment\Application\ProviderCheckout;
use Yiggle\Hive\Payment\Application\ProviderPayment;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;

#[AsPaymentProvider(self::ALIAS)]
final class <?= $class_name ?> implements PaymentProviderInterface
{
    public const string ALIAS = '<?= $alias ?>';

    public function isEnabled(): bool
    {
        return true;
    }

    /**
     * Create the payment and return the provider's payment id with the checkout URL: the webhook looks the payment
     * up by that reference. $payment->getSubmission() gives the submission, for a description or metadata.
     */
    public function startPayment(SubmissionPaymentInterface $payment): ?ProviderCheckout
    {
        $amountInMinor = $payment->getAmountMinor();
        $currency = $payment->getCurrency();

        throw new \LogicException(sprintf('Create a payment of %d cents in %s and return a ProviderCheckout with its id and checkout URL.', $amountInMinor, $currency));
    }

    /**
     * Fetch the payment from the provider: its status, and in minor units how much of it was refunded and charged
     * back in total. Throw on API errors: the webhook then answers 500 and the provider retries, instead of a paid
     * submission being marked as failed.
     */
    public function fetchPayment(string $transactionId): ProviderPayment
    {
        throw new \LogicException(sprintf('Fetch payment "%s" and return a ProviderPayment with its PaymentStatus and the refunded and charged-back minor amounts.', $transactionId));
    }
}
