<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Infrastructure\Sulu\Link;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkConfigurationBuilder;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkItem;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkProviderInterface;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkProviderPool;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Component\Translation\LocaleSwitcher;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Infrastructure\Sulu\Link\SuluAfterSendingPage;

final class SuluAfterSendingPageTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>|null, string|null}>
     */
    public static function links(): iterable
    {
        yield 'published page' => [[
            'provider' => 'page',
            'href' => 'thanks',
            'locale' => 'nl',
        ], 'https://example.test/nl/bedankt'];
        yield 'query and anchor' => [[
            'provider' => 'page',
            'href' => 'thanks',
            'locale' => 'nl',
            'query' => 'from=form',
            'anchor' => 'top',
        ], 'https://example.test/nl/bedankt?from=form#top'];
        yield 'no provider is a page, in the form\'s language' => [[
            'href' => 'thanks',
        ], 'https://example.test/en/thanks'];
        yield 'page gone or unpublished' => [[
            'provider' => 'page',
            'href' => 'removed',
        ], null];
        yield 'provider not installed' => [[
            'provider' => 'article',
            'href' => 'thanks',
        ], null];
        yield 'no page chosen' => [[
            'provider' => 'page',
            'locale' => 'nl',
        ], null];
        yield 'switch off' => [null, null];
    }

    /**
     * @param array<string, mixed>|null $link
     */
    #[DataProvider('links')]
    public function testResolvesTheChosenPage(?array $link, ?string $url): void
    {
        $form = new Form('form');
        $form->changeCompletionMessages($form->getCompletionMessages()->withSuccessLink($link));

        self::assertSame($url, $this->page()->urlOf($form));
    }

    private function page(): SuluAfterSendingPage
    {
        $requests = new RequestStack();
        $requests->push(Request::create('https://example.test/form'));

        return new SuluAfterSendingPage(
            new LinkProviderPool([
                'page' => new class() implements LinkProviderInterface {
                    public function getConfigurationBuilder(): LinkConfigurationBuilder
                    {
                        return LinkConfigurationBuilder::create();
                    }

                    public function preload(array $hrefs, string $locale, bool $published = true): iterable
                    {
                        return $published && $hrefs === ['thanks']
                            ? [new LinkItem('thanks', 'Thanks', $locale === 'nl' ? '/nl/bedankt' : '/en/thanks', true)]
                            : [];
                    }
                },
            ]),
            new UrlHelper($requests),
            new FormLocale(new LocaleSwitcher('en', []), 'en'),
        );
    }
}
