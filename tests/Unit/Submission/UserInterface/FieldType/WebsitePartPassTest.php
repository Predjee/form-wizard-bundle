<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\FieldType;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsitePartPass;

final class WebsitePartPassTest extends TestCase
{
    public function testAFieldTypeWithItsWebsitePartPasses(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.rating')
            ->addTag(AsFieldType::TAG, [
                'key' => 'rating',
            ])
            ->addTag(WebsiteFieldTypeInterface::TAG, [
                'key' => 'rating',
            ]);

        new WebsitePartPass()->process($container);

        $this->addToAssertionCount(1);
    }

    public function testAFieldTypeWithoutWebsitePartStopsTheBuildWithItsName(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.rating')->addTag(AsFieldType::TAG, [
            'key' => 'rating',
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Field type "rating" (app.rating)');

        new WebsitePartPass()->process($container);
    }
}
