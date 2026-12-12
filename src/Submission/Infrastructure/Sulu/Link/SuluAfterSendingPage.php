<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Link;

use Sulu\Bundle\MarkupBundle\Markup\Link\LinkProviderPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UrlHelper;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Completion\AfterSendingPageInterface;

/**
 * Resolves the chosen page through Sulu's link providers, as the link field stored it: only a published page
 * counts.
 *
 * @internal
 */
final readonly class SuluAfterSendingPage implements AfterSendingPageInterface
{
    private const string DEFAULT_PROVIDER = 'page';

    public function __construct(
        #[Autowire(service: 'sulu_markup.link_tag.provider_pool')]
        private LinkProviderPoolInterface $links,
        private UrlHelper $urls,
        private FormLocale $locale,
    ) {
    }

    #[\Override]
    public function urlOf(FormInterface $form): ?string
    {
        $messages = $form->getCompletionMessages();
        $link = $messages->getSuccessLink();
        if ($link === null || ! $messages->sendsVisitorsAway()) {
            return null;
        }

        $provider = self::text($link, 'provider') ?? self::DEFAULT_PROVIDER;
        if (! $this->links->hasProvider($provider)) {
            return null;
        }

        $locale = self::text($link, 'locale') ?? $this->locale->of($form);
        foreach ($this->links->getProvider($provider)->preload([(string) self::text($link, 'href')], $locale) as $item) {
            $url = $this->urls->getAbsoluteUrl((string) $item->getUrl());
            $query = self::text($link, 'query');
            $anchor = self::text($link, 'anchor');

            return $url . ($query !== null ? '?' . ltrim($query, '?') : '') . ($anchor !== null ? '#' . ltrim($anchor, '#') : '');
        }

        return null;
    }

    /**
     * @param array<string, mixed> $link
     */
    private static function text(array $link, string $key): ?string
    {
        $value = $link[$key] ?? null;

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
