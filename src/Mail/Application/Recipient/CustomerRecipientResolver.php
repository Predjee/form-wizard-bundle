<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Recipient;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\Composition\MailConditions;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The customer address is typed in by the visitor: read it from the configured field and
 * limit how often one address can be mailed, so a form cannot be used to flood an inbox.
 *
 * @internal
 */
final readonly class CustomerRecipientResolver
{
    public function __construct(
        private MailConditions $conditions,
        private ?AttemptLimiter $limiter = null,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.max_customer_mails')]
        private int $maxCustomerMails = 0,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.interval')]
        private int $interval = 3600,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function address(WizardFormInterface $wizard, WizardSubmissionInterface $submission): ?string
    {
        $toFieldKey = $wizard->getMailSettings()->getCustomerEmailToField();
        if (! $toFieldKey) {
            return null;
        }

        $customerEmail = $this->findValueRecursive($this->conditions->visibleData($wizard, $submission), $toFieldKey);

        return \is_string($customerEmail) && filter_var($customerEmail, \FILTER_VALIDATE_EMAIL) ? $customerEmail : null;
    }

    public function mayMail(WizardFormInterface $wizard, WizardSubmissionInterface $submission): bool
    {
        $address = $this->address($wizard, $submission);
        if ($address === null || $this->limiter === null || $this->limiter->attempt('customer_mail', mb_strtolower($address), $this->maxCustomerMails, $this->interval)) {
            return true;
        }

        $this->logger->warning('Form wizard: customer mail not sent, too many mails to this address.', [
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
