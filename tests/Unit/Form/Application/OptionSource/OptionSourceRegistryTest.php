<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\OptionSource;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\OptionSourceInterface;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\SourceOption;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopOptionSource;

final class OptionSourceRegistryTest extends TestCase
{
    public function testAFieldWithASourceGetsItsOptionsAndNeverStoresItsOwn(): void
    {
        $field = $this->field([
            'optionSource' => 'workshops',
            'options' => [[
                'value' => 'free',
                'label' => 'Free',
            ]],
        ]);

        $this->registry([
            'workshops' => new WorkshopOptionSource(),
        ])->applyTo($field);

        self::assertSame([[
            'label' => 'Morning <b>session</b>',
            'value' => 'morning',
            'price' => '25.00',
            'priceCents' => 2500,
            'taxCategory' => 'reduced',
            'itemReference' => 'workshop:morning',
        ], [
            'label' => 'Evening session',
            'value' => 'evening',
            'price' => '30.00',
            'priceCents' => 3000,
            'taxCategory' => null,
            'itemReference' => 'workshop:evening',
        ]], $field->getConfig()['options']);
        self::assertSame('workshops', $field->getConfig()['optionSource']);
    }

    public function testOnlyAChoiceWithPriceFieldTakesASource(): void
    {
        $field = $this->field([
            'optionSource' => 'workshops',
            'options' => [[
                'value' => 'own',
                'label' => 'Own',
            ]],
        ], CoreFieldType::TEXT);

        $this->registry([
            'workshops' => new WorkshopOptionSource(),
        ])->applyTo($field);

        self::assertNull($field->getOptionSource());
        self::assertSame(['own'], array_column($field->getConfig()['options'], 'value'));
    }

    public function testAnUnknownSourceOffersNothing(): void
    {
        $field = $this->field([
            'optionSource' => 'uninstalled',
        ]);

        $this->registry([])->applyTo($field);

        self::assertSame([], $field->getConfig()['options']);
    }

    /**
     * @param list<mixed> $options
     */
    #[DataProvider('misbehavingSources')]
    public function testAMisbehavingSourceOffersNothing(array $options): void
    {
        $source = new class($options) implements OptionSourceInterface {
            /**
             * @param list<mixed> $options
             */
            public function __construct(
                private readonly array $options,
            ) {
            }

            public function label(): string
            {
                return 'Broken';
            }

            public function options(): array
            {
                /** @var list<SourceOption> */
                return $this->options;
            }
        };

        self::assertSame([], $this->registry([
            'broken' => $source,
        ])->options('broken'));
    }

    /**
     * @return iterable<string, array{list<mixed>}>
     */
    public static function misbehavingSources(): iterable
    {
        yield 'a value twice' => [[new SourceOption('a', 'A'), new SourceOption('a', 'Another A')]];
        yield 'not a source option' => [[[
            'value' => 'a',
            'label' => 'A',
        ]]];
    }

    public function testASourceThatFailsOffersNothing(): void
    {
        $source = new class() implements OptionSourceInterface {
            public function label(): string
            {
                return 'Down';
            }

            public function options(): array
            {
                throw new \RuntimeException('Catalogue is down');
            }
        };

        self::assertSame([], $this->registry([
            'down' => $source,
        ])->options('down'));
    }

    public function testTheOptionsAreReadOncePerRequest(): void
    {
        $source = new class() implements OptionSourceInterface {
            public int $reads = 0;

            public function label(): string
            {
                return 'Counted';
            }

            public function options(): array
            {
                ++$this->reads;

                return [new SourceOption('a', 'A')];
            }
        };
        $registry = $this->registry([
            'counted' => $source,
        ]);

        $registry->options('counted');
        $registry->options('counted');
        self::assertSame(1, $source->reads);

        $registry->reset();
        $registry->options('counted');
        self::assertSame(2, $source->reads);
    }

    /**
     * @param array{0: string, 1: string, 2?: int, 3?: ?TaxCategory, 4?: ?string} $arguments
     */
    #[DataProvider('invalidOptions')]
    public function testAnInvalidOptionCannotBeMade(array $arguments): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SourceOption(...$arguments);
    }

    /**
     * @return iterable<string, array{array{0: string, 1: string, 2?: int, 3?: ?TaxCategory, 4?: ?string}}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'negative price' => [['a', 'A', -1]];
        yield 'empty value' => [[' ', 'A']];
        yield 'empty label' => [['a', '']];
        yield 'control character in the label' => [['a', "A\nB"]];
        yield 'long item reference' => [['a', 'A', 0, null, str_repeat('x', 256)]];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function field(array $config, string $type = CoreFieldType::CHOICE_WITH_PRICE): WizardField
    {
        $field = new WizardField();
        $field->setType($type);
        $field->setConfig($config);

        return $field;
    }

    /**
     * @param array<string, OptionSourceInterface> $sources
     */
    private function registry(array $sources): OptionSourceRegistry
    {
        return new OptionSourceRegistry(new ServiceLocator(array_map(static fn (OptionSourceInterface $source): \Closure => static fn (): OptionSourceInterface => $source, $sources)));
    }
}
