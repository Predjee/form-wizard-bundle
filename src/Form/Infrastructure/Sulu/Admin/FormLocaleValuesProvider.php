<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin;

use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Choices for the form's language: "site default" plus every locale of every webspace.
 *
 * @internal
 */
final readonly class FormLocaleValuesProvider
{
    public const string DEFAULT = 'default';

    public function __construct(
        private WebspaceManagerInterface $webspaces,
        private TranslatorInterface $translator,
        #[Autowire(param: 'kernel.default_locale')]
        private string $defaultLocale,
    ) {
    }

    /**
     * @return list<array{name: string, title: string}>
     */
    public function getValues(): array
    {
        $values = [[
            'name' => self::DEFAULT,
            'title' => $this->translator->trans('yiggle_form_wizard.form.locale_default', [
                '%locale%' => $this->title($this->defaultLocale),
            ], 'admin'),
        ]];

        $locales = [];
        foreach ($this->webspaces->getAllLocalesByWebspaces() as $localizations) {
            foreach (array_keys($localizations) as $locale) {
                $locales[(string) $locale] = true;
            }
        }
        ksort($locales);

        foreach (array_keys($locales) as $locale) {
            $values[] = [
                'name' => (string) $locale,
                'title' => $this->title((string) $locale),
            ];
        }

        return $values;
    }

    private function title(string $locale): string
    {
        if (! \extension_loaded('intl')) {
            return $locale;
        }

        $name = \Locale::getDisplayName($locale, $this->translator->getLocale());

        return \is_string($name) && $name !== '' && $name !== $locale ? \sprintf('%s (%s)', $name, $locale) : $locale;
    }
}
