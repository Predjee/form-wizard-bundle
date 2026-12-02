<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Form;

use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;

/**
 * Renders a settings summary the way the admin does: the bundle's admin translations as ICU messages.
 */
final class SummarySentences
{
    private static ?Translator $translator = null;

    public static function render(?SettingsSummary $summary, string $locale): string
    {
        if ($summary === null) {
            return '';
        }

        return self::translator()->trans($summary->key, $summary->parameters, 'admin', $locale);
    }

    private static function translator(): Translator
    {
        if (self::$translator === null) {
            self::$translator = new Translator('en');
            self::$translator->addLoader('yaml', new YamlFileLoader());
            foreach (['en', 'nl'] as $locale) {
                self::$translator->addResource('yaml', \dirname(__DIR__, 3) . '/translations/admin.' . $locale . '.yaml', $locale, 'admin+intl-icu');
            }
        }

        return self::$translator;
    }
}
