<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Check;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\SetupCheckFactsPass;

/**
 * A mailer transport that delivers mail, and a sender address other than the placeholder default.
 *
 * @internal
 */
final readonly class MailerCheck implements SetupCheckInterface
{
    private const string PLACEHOLDER_SENDER = 'noreply@domain.tld';

    /**
     * @param array<string, string> $dsns transport name => DSN
     * @param array{notifiers: array{email: array{default_from_email: string}}} $config
     */
    public function __construct(
        #[Autowire(param: SetupCheckFactsPass::MAILER_DSNS)]
        private array $dsns,
        #[Autowire(param: 'yiggle_form_wizard.config')]
        private array $config,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        return [$this->transport(), $this->sender()];
    }

    private function transport(): CheckResult
    {
        $label = 'Mailer transport';
        if ($this->dsns === []) {
            return CheckResult::error($label, 'No mailer configured; set framework.mailer.dsn (MAILER_DSN).');
        }

        // Only the scheme is shown: the rest of a DSN holds credentials.
        $schemes = [];
        foreach ($this->dsns as $name => $dsn) {
            $schemes[$name] = strtolower(strtok($dsn, ':') ?: '');
        }

        $discarding = array_keys(array_filter($schemes, static fn (string $scheme): bool => $scheme === 'null'));
        if ($discarding !== []) {
            return CheckResult::warning($label, \sprintf('Transport "%s" uses null://, so mails are discarded; set MAILER_DSN to a real transport outside development.', implode('", "', $discarding)));
        }

        return CheckResult::ok($label, \sprintf('Configured (%s).', implode(', ', array_map(
            static fn (string $name, string $scheme): string => $name . ': ' . $scheme . '://',
            array_keys($schemes),
            $schemes,
        ))));
    }

    private function sender(): CheckResult
    {
        $label = 'Mail sender';
        $from = $this->config['notifiers']['email']['default_from_email'];
        if (trim((string) $from) === '') {
            return CheckResult::warning($label, 'No default sender is set, so mails of forms without their own sender fail; set YIGGLE_FORM_WIZARD_DEFAULT_FROM_EMAIL or yiggle_form_wizard.notifiers.email.default_from_email.');
        }
        if ($from === self::PLACEHOLDER_SENDER) {
            return CheckResult::warning($label, \sprintf('The default sender is the placeholder "%s"; set yiggle_form_wizard.notifiers.email.default_from_email to an address your mailer may send from.', $from));
        }

        return CheckResult::ok($label, \sprintf('Mails are sent from "%s" unless a form sets its own sender.', $from));
    }
}
