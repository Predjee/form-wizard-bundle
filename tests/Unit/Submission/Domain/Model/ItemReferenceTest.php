<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Domain\Model;

use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;

final class ItemReferenceTest extends TestCase
{
    public function testTheBundlesOwnReferencesNameTheirForm(): void
    {
        self::assertSame('form:f-1', ItemReference::form('f-1')->value);
        self::assertSame('form:f-1:option:s-1:size:XL', ItemReference::option('f-1', 's-1', 'size', 'XL')->value);
        self::assertSame('f-1', ItemReference::option('f-1', 's-1', 'size', 'XL')->formUuid());
        self::assertSame('f-1', ItemReference::form('f-1')->formUuid());
        self::assertNull(new ItemReference('shop:variant:42')->formUuid());
    }

    public function testALongOptionValueIsShortenedToItsHash(): void
    {
        $reference = ItemReference::option('f-1', 's-1', 'size', str_repeat('x', 300));

        self::assertLessThanOrEqual(ItemReference::MAX_LENGTH, \strlen($reference->value));
        self::assertTrue($reference->equals(ItemReference::option('f-1', 's-1', 'size', str_repeat('x', 300))));
        self::assertFalse($reference->equals(ItemReference::option('f-1', 's-1', 'size', str_repeat('y', 300))));
    }

    public function testAnEmptyOrTooLongReferenceIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ItemReference(str_repeat('x', 256));
    }
}
