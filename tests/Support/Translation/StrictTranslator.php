<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Translation;

use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Translates as the translator it wraps, and records every key of the bundle that the requested locale does not
 * define itself, so a key shown to a user or a fallback to English fails the test that asked for it.
 */
final class StrictTranslator implements TranslatorInterface, TranslatorBagInterface, LocaleAwareInterface
{
    public const array DOMAINS = ['admin', 'yiggle_hive'];

    public const array LOCALES = ['en', 'nl'];

    private const string KEY_PREFIX = 'yiggle_hive.';

    /**
     * Keys the code asks for knowing they may not exist: a host's own payment provider is named by its alias.
     */
    private const array OPTIONAL = ['/^yiggle_hive\.commerce\.payment_provider\./'];

    /**
     * @var list<string>
     */
    private static array $missing = [];

    public function __construct(
        private readonly TranslatorInterface&TranslatorBagInterface&LocaleAwareInterface $inner,
    ) {
    }

    /**
     * A translator over the bundle's own translation files, for tests that build admin metadata or labels without a
     * kernel.
     */
    public static function ofBundle(string $locale = 'en'): self
    {
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        foreach (self::DOMAINS as $domain) {
            foreach (self::LOCALES as $translationLocale) {
                $translator->addResource('yaml', \dirname(__DIR__, 3) . '/translations/' . $domain . '.' . $translationLocale . '.yaml', $translationLocale, $domain);
            }
        }

        return new self($translator);
    }

    /**
     * @return list<string> `locale domain: key` of every key asked for without a translation since the last forget()
     */
    public static function missing(): array
    {
        return array_values(array_unique(self::$missing));
    }

    public static function forget(): void
    {
        self::$missing = [];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[\Override]
    public function trans(?string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $id ??= '';
        $domain ??= 'messages';
        if (str_starts_with($id, self::KEY_PREFIX) && \in_array($domain, self::DOMAINS, true) && ! self::isOptional($id)) {
            $locale ??= $this->inner->getLocale();
            if (! $this->inner->getCatalogue($locale)->defines($id, $domain)) {
                self::$missing[] = \sprintf('%s %s: %s', $locale, $domain, $id);
            }
        }

        return $this->inner->trans($id, $parameters, $domain, $locale);
    }

    #[\Override]
    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        return $this->inner->getCatalogue($locale);
    }

    #[\Override]
    public function getCatalogues(): array
    {
        return $this->inner->getCatalogues();
    }

    #[\Override]
    public function setLocale(string $locale): void
    {
        $this->inner->setLocale($locale);
    }

    #[\Override]
    public function getLocale(): string
    {
        return $this->inner->getLocale();
    }

    private static function isOptional(string $id): bool
    {
        return array_any(self::OPTIONAL, static fn (string $pattern): bool => preg_match($pattern, $id) === 1);
    }
}
