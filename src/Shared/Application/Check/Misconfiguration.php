<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Application\Check;

/**
 * A known host misconfiguration: the message names the option or service and how to fix it, instead of the raw
 * Messenger, Sulu or payment provider error it would otherwise surface as.
 *
 * @internal
 */
final class Misconfiguration extends \LogicException
{
    private const string CHECK_HINT = 'Run "bin/console yiggle:form-wizard:check" to verify the setup.';

    /**
     * @param class-string $message
     */
    public static function synchronousMessage(string $message, ?\Throwable $previous = null): self
    {
        return new self(\sprintf(
            '"%s" must be handled synchronously by exactly one handler, but Messenger returned no result. It is probably'
            . ' routed to a transport: remove it, or a wildcard that matches it such as "Yiggle\FormWizardBundle\*" or'
            . ' "*", from framework.messenger.routing. %s',
            $message,
            self::CHECK_HINT,
        ), 0, $previous);
    }

    public static function missingListMetadata(string $list): self
    {
        return new self(\sprintf(
            'The Sulu list metadata "%s" was not found. Register YiggleFormWizardBundle for all environments in'
            . ' config/bundles.php and clear the admin cache with "bin/adminconsole cache:clear".',
            $list,
        ));
    }

    public static function mollieNotConfigured(): self
    {
        return new self(
            'Mollie is not configured, so no Mollie payment can be created or refreshed. Set'
            . ' "yiggle_form_wizard.commerce.payment.mollie.api_key" (for example to'
            . ' "%env(YIGGLE_FORM_WIZARD_MOLLIE_API_KEY)%"), or choose another payment provider on the form. '
            . self::CHECK_HINT,
        );
    }

    public static function mollieWebhookOnLocalhost(): self
    {
        return new self(
            'Mollie cannot call a webhook on localhost. Set "yiggle_form_wizard.commerce.payment.mollie.webhook_url_base"'
            . ' to a public tunnel URL, or use the "fake" payment provider for local testing.',
        );
    }
}
