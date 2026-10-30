<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\Mail\MailTemplateRenderer;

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
}
