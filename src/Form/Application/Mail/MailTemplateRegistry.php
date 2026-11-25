<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Mail;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Mail templates a developer registered under `yiggle_form_wizard.mail.templates`; editors pick one by name.
 *
 * @internal
 */
final readonly class MailTemplateRegistry
{
    public const string DEFAULT_HTML = '@YiggleFormWizard/mail/emails/wizard_mail.html.twig';

    public const string DEFAULT_TEXT = '@YiggleFormWizard/mail/emails/wizard_mail.txt.twig';

    /**
     * @param array<string, array{label: string, html: string, text: string|null}> $templates
     */
    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.mail.templates')]
        private array $templates = [],
    ) {
    }

    /**
     * @return array<string, string> name => label
     */
    public function choices(): array
    {
        return array_map(static fn (array $template): string => $template['label'], $this->templates);
    }

    public function has(?string $name): bool
    {
        return $name !== null && isset($this->templates[$name]);
    }

    public function html(?string $name): string
    {
        return $this->has($name) ? $this->templates[(string) $name]['html'] : self::DEFAULT_HTML;
    }

    public function text(?string $name): string
    {
        return $this->has($name) ? ($this->templates[(string) $name]['text'] ?? self::DEFAULT_TEXT) : self::DEFAULT_TEXT;
    }
}
