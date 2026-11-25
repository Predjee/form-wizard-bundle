<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\FieldType\Handler;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\RepeatableGroupFieldTypeHandler;

final class RepeatableGroupFieldTypeHandlerTest extends TestCase
{
    public function testItEnforcesConfiguredMinimumAndMaximum(): void
    {
        $constraint = $this->getCountConstraint([
            'minRows' => 2,
            'maxRows' => 4,
        ]);

        self::assertSame(2, $constraint->min);
        self::assertSame(4, $constraint->max);
        self::assertCount(1, Validation::createValidator()->validate([[]], $constraint));
        self::assertCount(0, Validation::createValidator()->validate([[], []], $constraint));
        self::assertCount(1, Validation::createValidator()->validate([[], [], [], [], []], $constraint));
    }

    public function testItUsesGlobalLimitWithoutConfiguredMaximum(): void
    {
        $constraint = $this->getCountConstraint([]);

        self::assertSame(50, $constraint->max);
        self::assertCount(0, Validation::createValidator()->validate(array_fill(0, 50, []), $constraint));
        self::assertCount(1, Validation::createValidator()->validate(array_fill(0, 51, []), $constraint));
    }

    public function testGlobalLimitCapsConfiguredMaximum(): void
    {
        $constraint = $this->getCountConstraint([
            'maxRows' => 100,
        ]);

        self::assertSame(50, $constraint->max);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function getCountConstraint(array $config): Count
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id): string => $id
        );

        $handler = new RepeatableGroupFieldTypeHandler(
            new WizardFieldTypeRegistry(new ServiceLocator([])),
            $translator,
            50
        );

        foreach ($handler->getConstraints($config) as $constraint) {
            if ($constraint instanceof Count) {
                return $constraint;
            }
        }

        self::fail('Expected a Count constraint.');
    }
}
