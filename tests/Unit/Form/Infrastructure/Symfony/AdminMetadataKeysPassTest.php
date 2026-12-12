<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Symfony;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\DecoratorServicePass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormInterface;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormAddForm;
use Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormsList;
use Yiggle\Hive\Form\Infrastructure\Symfony\DependencyInjection\Compiler\AdminMetadataKeysPass;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Metadata\FailedMessagesList;

final class AdminMetadataKeysPassTest extends TestCase
{
    public function testDistinctKeysPass(): void
    {
        $container = new ContainerBuilder();
        $container->register(FormsList::class, FormsList::class)->addTag(AdminListInterface::TAG);
        $container->register(FailedMessagesList::class, FailedMessagesList::class)->addTag(AdminListInterface::TAG);
        $container->register(FormAddForm::class, FormAddForm::class)->addTag(AdminFormInterface::TAG);

        new AdminMetadataKeysPass()->process($container);

        $this->addToAssertionCount(1);
    }

    public function testTwoListsWithTheSameKeyFailNamingBoth(): void
    {
        $container = new ContainerBuilder();
        $container->register(FormsList::class, FormsList::class)->addTag(AdminListInterface::TAG);
        $container->register('app.forms_list', FormsList::class)->addTag(AdminListInterface::TAG);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Services "' . FormsList::class . '" and "app.forms_list" both use the key "hive_forms_list".');
        new AdminMetadataKeysPass()->process($container);
    }

    public function testADecoratorReplacesTheListItDecorates(): void
    {
        $container = new ContainerBuilder();
        $container->register(FormsList::class, FormsList::class)->addTag(AdminListInterface::TAG);
        $container->register('app.forms_list', FormsList::class)->setDecoratedService(FormsList::class);

        new DecoratorServicePass()->process($container);
        new AdminMetadataKeysPass()->process($container);

        self::assertSame(['app.forms_list'], array_keys($container->findTaggedServiceIds(AdminListInterface::TAG)));
    }

    public function testATaggedServiceWithoutTheInterfaceFails(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.list', \stdClass::class)->addTag(AdminListInterface::TAG);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Service "app.list" is tagged "' . AdminListInterface::TAG . '" but does not implement ' . AdminListInterface::class . '.');
        new AdminMetadataKeysPass()->process($container);
    }
}
