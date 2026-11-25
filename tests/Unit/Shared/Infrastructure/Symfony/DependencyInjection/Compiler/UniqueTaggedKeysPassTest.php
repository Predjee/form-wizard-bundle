<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared\Infrastructure\Symfony\DependencyInjection\Compiler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Yiggle\FormWizardBundle\Shared\Infrastructure\Symfony\DependencyInjection\Compiler\UniqueTaggedKeysPass;

final class UniqueTaggedKeysPassTest extends TestCase
{
    private const string TAG = 'yiggle_form_wizard.field_type_handler';

    public function testUniqueKeysPass(): void
    {
        $container = $this->container([
            'a' => [
                'key' => 'text',
            ],
            'b' => [
                'key' => 'email',
            ],
        ]);

        $this->pass()->process($container);

        $this->addToAssertionCount(1);
    }

    public function testDuplicateKeyFailsTheBuild(): void
    {
        $container = $this->container([
            'a' => [
                'key' => 'text',
            ],
            'b' => [
                'key' => 'text',
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Services "a" and "b" both register key "text"');

        $this->pass()->process($container);
    }

    public function testMissingKeyFailsTheBuild(): void
    {
        $container = $this->container([
            'a' => [],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Service "a" is tagged "' . self::TAG . '" without a "key"');

        $this->pass()->process($container);
    }

    public function testAbstractServicesAreIgnored(): void
    {
        $container = $this->container([
            'a' => [
                'key' => 'text',
            ],
        ]);
        $container->setDefinition('base', new Definition()->setAbstract(true)->addTag(self::TAG));

        $this->pass()->process($container);

        $this->addToAssertionCount(1);
    }

    /**
     * @param array<string, array<string, string>> $services service id => tag attributes
     */
    private function container(array $services): ContainerBuilder
    {
        $container = new ContainerBuilder();
        foreach ($services as $id => $attributes) {
            $container->setDefinition($id, new Definition(\stdClass::class)->addTag(self::TAG, $attributes));
        }

        return $container;
    }

    private function pass(): UniqueTaggedKeysPass
    {
        return new UniqueTaggedKeysPass([
            self::TAG => 'key',
        ]);
    }
}
