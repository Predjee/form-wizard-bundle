<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Notification\Application\Mail\Template;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Notification\Application\Mail\Template\MailTemplateRenderer;

final class MailTemplateRendererTest extends TestCase
{
    public function testReplacesKnownVariablesAndFallbacks(): void
    {
        $rendered = new MailTemplateRenderer()->render('Dear {{ first_name }}, ref {{reference}}. Hi {{nickname|friend}}! {{unknown}}', [
            'first_name' => 'Ann',
            'reference' => 'R-1',
            'nickname' => '',
        ], false);

        self::assertSame('Dear Ann, ref R-1. Hi friend!', $rendered);
    }

    public function testEscapesValuesInHtml(): void
    {
        $rendered = new MailTemplateRenderer()->render('<p>{{name}}</p>', [
            'name' => '<script>x</script>',
        ], true);

        self::assertSame('<p>&lt;script&gt;x&lt;/script&gt;</p>', $rendered);
    }

    public function testSubjectsStayOnOneLine(): void
    {
        self::assertSame('New: a b', new MailTemplateRenderer()->render('New: {{name}}', [
            'name' => "a\r\nb",
        ], false));
    }

    public function testTextWithoutVariablesIsUntouched(): void
    {
        self::assertSame('<p>{not a variable}</p>', new MailTemplateRenderer()->render('<p>{not a variable}</p>', [], true));
    }

    public function testRepeatsABlockPerRow(): void
    {
        $lists = [
            'participants' => [
                [
                    'nr' => '1',
                    'firstName' => 'Jan',
                    'distance' => '5 km',
                ],
                [
                    'nr' => '2',
                    'firstName' => '<b>Piet</b>',
                    'distance' => '10 km',
                ],
            ],
        ];
        $text = '<p>Hi {{parent}}</p><p>{{#participants}}</p><p>{{nr}}. {{firstName}} – {{distance}} ({{parent}})</p><p>{{/participants}}</p>';

        self::assertSame(
            '<p>Hi Anna</p><p>1. Jan – 5 km (Anna)</p><p>2. &lt;b&gt;Piet&lt;/b&gt; – 10 km (Anna)</p>',
            new MailTemplateRenderer()->render($text, [
                'parent' => 'Anna',
            ], true, $lists),
        );
    }

    public function testAMissingListRendersNothing(): void
    {
        self::assertSame('<p>Done</p>', new MailTemplateRenderer()->render('<p>{{#participants}}</p><p>{{nr}}</p><p>{{/participants}}</p><p>Done</p>', [], true));
    }

    public function testAnswersThatLookLikeVariablesStayText(): void
    {
        $rendered = new MailTemplateRenderer()->render('{{#people}}{{name}};{{/people}} {{comment}}', [
            'secret' => 'internal',
            'comment' => '{{secret}}',
        ], false, [
            'people' => [[
                'name' => '{{secret}}',
            ]],
        ]);

        self::assertSame('{{secret}}; {{secret}}', $rendered);
    }
}
