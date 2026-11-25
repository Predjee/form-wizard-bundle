<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\FieldType\Handler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\IsTrue;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\ConsentFieldTypeHandler;

final class ConsentFieldTypeHandlerTest extends TestCase
{
    public function testIsNeverTickedBeforehand(): void
    {
        $options = new ConsentFieldTypeHandler()->buildSymfonyOptions([
            'required' => true,
        ]);

        self::assertFalse($options['data']);
        self::assertTrue($options['required']);
        self::assertArrayNotHasKey('help', $options);
    }

    public function testRequiredConsentMustBeTicked(): void
    {
        $handler = new ConsentFieldTypeHandler();

        $constraints = $handler->getConstraints([
            'required' => true,
        ]);
        self::assertCount(1, $constraints);
        self::assertInstanceOf(IsTrue::class, $constraints[0]);
        self::assertSame([], $handler->getConstraints([
            'required' => false,
        ]));
    }

    public function testLinksToThePrivacyStatementWithEscapedText(): void
    {
        $options = new ConsentFieldTypeHandler()->buildSymfonyOptions([
            'linkUrl' => ' https://example.com/privacy?a=1&b=2 ',
            'linkText' => 'Privacy <statement>',
        ]);

        self::assertSame(
            '<a href="https://example.com/privacy?a=1&amp;b=2" target="_blank" rel="noopener">Privacy &lt;statement&gt;</a>',
            $options['help'],
        );
        self::assertTrue($options['help_html']);
    }

    public function testRelativeLinkUsesTheUrlWithoutText(): void
    {
        $options = new ConsentFieldTypeHandler()->buildSymfonyOptions([
            'linkUrl' => '/privacy',
        ]);

        self::assertSame('<a href="/privacy" target="_blank" rel="noopener">/privacy</a>', $options['help']);
    }

    #[DataProvider('unsafeUrls')]
    public function testUnsafeLinksAreDropped(string $url): void
    {
        $options = new ConsentFieldTypeHandler()->buildSymfonyOptions([
            'linkUrl' => $url,
            'linkText' => 'Privacy',
        ]);

        self::assertArrayNotHasKey('help', $options);
        self::assertArrayNotHasKey('help_html', $options);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'protocol relative' => ['//evil.example/privacy'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'relative without slash' => ['privacy'];
    }
}
