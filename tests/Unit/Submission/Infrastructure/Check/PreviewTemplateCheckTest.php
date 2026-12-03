<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Infrastructure\Check;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckStatus;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Check\PreviewTemplateCheck;

final class PreviewTemplateCheckTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, CheckStatus}>
     */
    public static function templates(): iterable
    {
        yield 'webspace default' => [null, CheckStatus::Ok];
        yield 'existing template' => ['pages/preview.html.twig', CheckStatus::Ok];
        yield 'missing template' => ['pages/missing.html.twig', CheckStatus::Error];
    }

    #[DataProvider('templates')]
    public function testReportsWhetherTheTemplateExists(?string $template, CheckStatus $status): void
    {
        $twig = new Environment(new ArrayLoader([
            'pages/preview.html.twig' => '',
        ]));

        $results = new PreviewTemplateCheck($twig, $template)->check();

        self::assertCount(1, $results);
        self::assertSame($status, $results[0]->status);
    }
}
