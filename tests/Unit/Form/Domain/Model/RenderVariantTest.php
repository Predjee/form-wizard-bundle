<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\RenderVariant;

final class RenderVariantTest extends TestCase
{
    public function testTryFromWorks(): void
    {
        self::assertSame(RenderVariant::Card, RenderVariant::tryFrom('card'));
        self::assertNull(RenderVariant::tryFrom('does-not-exist'));
    }
}
