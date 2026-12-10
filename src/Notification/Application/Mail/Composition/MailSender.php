<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Composition;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Who a form's mails come from: the form's own sender, otherwise the bundle's default.
 *
 * @internal
 */
final readonly class MailSender
{
    public function __construct(
        #[Autowire(param: 'yiggle_hive.notifiers.email.default_from_email')]
        private string $defaultFromEmail,
        #[Autowire(param: 'yiggle_hive.notifiers.email.default_from_name')]
        private string $defaultFromName,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @return array{email: string, name: string}|null null when neither the form nor the bundle has a valid address
     */
    public function of(WizardFormInterface $wizard): ?array
    {
        $settings = $wizard->getMailSettings();
        $email = $settings->getFromEmail() ?: $this->defaultFromEmail;
        if (! filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $this->logger->warning('A mail of form "{form}" is not sent: neither the form nor the bundle has a valid sender address.', [
                'form' => $wizard->getUuid(),
            ]);

            return null;
        }

        return [
            'email' => $email,
            'name' => $settings->getFromName() ?: $this->defaultFromName,
        ];
    }
}
