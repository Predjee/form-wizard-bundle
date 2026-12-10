<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\FieldType;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Domain\FieldType\DisplayOnlyFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeHandlerInterface;

final class FieldTypeRegistryTest extends TestCase
{
    public function testADisplayOnlyTypeTakesNoAnswers(): void
    {
        $notice = $this->createStubForIntersectionOfInterfaces([FieldTypeHandlerInterface::class, DisplayOnlyFieldTypeInterface::class]);
        $text = $this->createStub(FieldTypeHandlerInterface::class);
        $registry = new FieldTypeRegistry(new ServiceLocator([
            'host_notice' => static fn (): object => $notice,
            'text' => static fn (): object => $text,
        ]));

        self::assertFalse($registry->takesAnswers('host_notice'));
        self::assertTrue($registry->takesAnswers('text'));
        self::assertTrue($registry->takesAnswers('removed_type'), 'An answer of a type that is gone stays in the data.');
    }
}
