<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\WizardRenderVariant;

final class WizardRenderVariantTest extends TestCase
{
    public function testTryFromWorks(): void
    {
        self::assertSame(WizardRenderVariant::Card, WizardRenderVariant::tryFrom('card'));
        self::assertNull(WizardRenderVariant::tryFrom('does-not-exist'));
    }
}
