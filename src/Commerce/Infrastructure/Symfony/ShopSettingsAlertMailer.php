<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsAlertInterface;

/**
 * A plain-text mail in the language of the administrator who saved; it names what changed, never the new values,
 * so the mail itself gives nothing away.
 *
 * @internal
 */
final readonly class ShopSettingsAlertMailer implements ShopSettingsAlertInterface
{
    private const string KEY = 'yiggle_form_wizard.commerce.shop_settings.alert.';

    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        #[Autowire(param: 'yiggle_form_wizard.notifiers.email.default_from_email')]
        private string $fromEmail,
        #[Autowire(param: 'yiggle_form_wizard.notifiers.email.default_from_name')]
        private string $fromName,
    ) {
    }

    #[\Override]
    public function sensitiveSettingsChanged(array $settings, array $recipients): void
    {
        if ($settings === [] || $recipients === []) {
            return;
        }

        $names = array_map(fn (string $setting): string => '- ' . $this->trans('settings.' . $setting), $settings);
        $this->mailer->send(new Email()
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to(...$recipients)
            ->subject($this->trans('subject'))
            ->text($this->trans('body', [
                '{settings}' => implode("\n", $names),
            ])));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans(self::KEY . $key, $parameters, 'admin');
    }
}
