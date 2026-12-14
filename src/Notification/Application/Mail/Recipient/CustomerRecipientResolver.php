<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Recipient;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Notification\Application\Mail\Composition\MailConditions;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The customer address is typed in by the visitor: read it from the configured field and
 * limit how often one address can be mailed, so a form cannot be used to flood an inbox.
 *
 * @internal
 */
final readonly class CustomerRecipientResolver
{
    public const string LIMITER = 'yiggle_hive.rate_limit.customer_mails';

    public function __construct(
        private MailConditions $conditions,
        #[Autowire(service: self::LIMITER)]
        private ?RateLimiterFactoryInterface $limiter = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function address(FormInterface $form, SubmissionInterface $submission): ?string
    {
        $toFieldKey = $form->getMailSettings()->getCustomerEmailToField();
        if (! $toFieldKey) {
            return null;
        }

        $customerEmail = $this->findValueRecursive($this->conditions->visibleData($form, $submission), $toFieldKey);

        return \is_string($customerEmail) && filter_var($customerEmail, \FILTER_VALIDATE_EMAIL) ? $customerEmail : null;
    }

    public function mayMail(FormInterface $form, SubmissionInterface $submission): bool
    {
        $address = $this->address($form, $submission);
        if ($address === null || $this->limiter === null || $this->limiter->create(RateLimitPolicy::key(mb_strtolower($address)))->consume()->isAccepted()) {
            return true;
        }

        $this->logger->warning('Yiggle Hive: customer mail not sent, too many mails to this address.', [
            'submission' => $submission->getUuid(),
        ]);

        return false;
    }

    /**
     * @param array<mixed> $data
     */
    private function findValueRecursive(array $data, string $targetKey): ?string
    {
        foreach ($data as $key => $value) {
            if ($key === $targetKey && \is_string($value)) {
                return $value;
            }
            if (\is_array($value)) {
                $result = $this->findValueRecursive($value, $targetKey);
                if ($result) {
                    return $result;
                }
            }
        }

        return null;
    }
}
