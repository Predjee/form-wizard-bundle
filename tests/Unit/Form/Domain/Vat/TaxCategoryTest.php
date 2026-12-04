<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Domain\Vat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

final class TaxCategoryTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, ?TaxCategory}>
     */
    public static function settings(): iterable
    {
        yield 'standard' => ['standard', TaxCategory::Standard];
        yield 'second reduced' => ['reduced_2', TaxCategory::SecondReduced];
        yield '0.5: 21' => ['21', TaxCategory::Standard];
        yield '0.5: 9' => ['9', TaxCategory::Reduced];
        yield '0.5: 0' => ['0', TaxCategory::Zero];
        yield '0.5: 0 as a number' => [0, TaxCategory::Zero];
        yield '0.5: exempt' => ['exempt', TaxCategory::Exempt];
        yield 'none' => ['', null];
        yield 'missing' => [null, null];
        yield 'unknown' => ['12', null];
        yield 'not a scalar' => [['standard'], null];
    }

    #[DataProvider('settings')]
    public function testReadsThePriceFieldSetting(mixed $setting, ?TaxCategory $expected): void
    {
        self::assertSame($expected, TaxCategory::fromConfig($setting));
    }
}
