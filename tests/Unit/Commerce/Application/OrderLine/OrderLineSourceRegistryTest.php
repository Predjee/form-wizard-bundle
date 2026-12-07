<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Commerce\Application\OrderLine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\SourceLine;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

final class OrderLineSourceRegistryTest extends TestCase
{
    public function testOnlyTheSourcesOfTheFormsKindAddLinesOncePerRequest(): void
    {
        $cart = $this->source([new SourceLine('Workbook', quantity: 2, unitCents: 1500)]);
        $registry = $this->registry([
            'cart' => $cart,
            'other' => $this->source([new SourceLine('Other')]),
        ], [
            'cart' => 'checkout',
            'other' => 'form',
        ]);
        $form = (new WizardForm('shop'))->setKind('checkout');

        self::assertSame(['cart'], array_keys($registry->linesFor($form, 'EUR')));
        self::assertSame(3000, $registry->linesFor($form, 'EUR')['cart'][0]->totalCents());
        self::assertSame(1, $cart->calls);

        $registry->reset();
        $registry->linesFor($form, 'EUR');
        self::assertSame(2, $cart->calls);
    }

    /**
     * @param list<mixed> $lines
     */
    #[DataProvider('refusedLines')]
    public function testASourceThatMisbehavesAddsNothing(array $lines, bool $throws = false): void
    {
        $logger = new class() extends AbstractLogger {
            public int $errors = 0;

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                ++$this->errors;
            }
        };
        $registry = new OrderLineSourceRegistry(new ServiceLocator([
            'cart' => fn (): OrderLineSourceInterface => $this->source($lines, $throws),
        ]), [
            'cart' => 'checkout',
        ], $logger);

        self::assertSame([], $registry->linesFor((new WizardForm('shop'))->setKind('checkout'), 'EUR'));
        self::assertSame(1, $logger->errors);
    }

    /**
     * @return iterable<string, array{0: list<mixed>, 1?: bool}>
     */
    public static function refusedLines(): iterable
    {
        yield 'failing' => [[], true];
        yield 'not a line' => [[new SourceLine('Fine'), 'Free money']];
        yield 'other currency' => [[new SourceLine('Dollars', currency: 'USD')]];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidLines')]
    public function testALineIsCheckedWhenMade(array $arguments): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SourceLine(...$arguments);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidLines(): iterable
    {
        yield 'empty label' => [[
            'label' => ' ',
        ]];
        yield 'control character' => [[
            'label' => "Tab\there",
        ]];
        yield 'negative price' => [[
            'label' => 'Gift',
            'unitCents' => -1,
        ]];
        yield 'huge price' => [[
            'label' => 'Gold',
            'unitCents' => SourceLine::MAX_UNIT_CENTS + 1,
        ]];
        yield 'no quantity' => [[
            'label' => 'None',
            'quantity' => 0,
        ]];
        yield 'huge quantity' => [[
            'label' => 'Many',
            'quantity' => SourceLine::MAX_QUANTITY + 1,
        ]];
        yield 'unknown currency' => [[
            'label' => 'Coins',
            'currency' => 'euro',
        ]];
        yield 'bad item reference' => [[
            'label' => 'Item',
            'itemReference' => '',
        ]];
        yield 'control character in description' => [[
            'label' => 'Text',
            'description' => "Bell\x07",
        ]];
    }

    public function testADescriptionMayHaveLineBreaks(): void
    {
        self::assertSame("Two\nlines", (new SourceLine('Text', description: "Two\nlines"))->description);
    }

    /**
     * @param array<string, OrderLineSourceInterface> $sources
     * @param array<string, string> $kinds
     */
    private function registry(array $sources, array $kinds): OrderLineSourceRegistry
    {
        return new OrderLineSourceRegistry(new ServiceLocator(array_map(
            static fn (OrderLineSourceInterface $source): \Closure => static fn (): OrderLineSourceInterface => $source,
            $sources,
        )), $kinds);
    }

    /**
     * @param list<mixed> $lines
     * @return OrderLineSourceInterface&object{calls: int}
     */
    private function source(array $lines, bool $throws = false): OrderLineSourceInterface
    {
        return new class($lines, $throws) implements OrderLineSourceInterface {
            public int $calls = 0;

            /**
             * @param list<mixed> $lines
             */
            public function __construct(
                private readonly array $lines,
                private readonly bool $throws,
            ) {
            }

            public function lines(WizardFormInterface $form): array
            {
                ++$this->calls;
                if ($this->throws) {
                    throw new \RuntimeException('Cart unreachable.');
                }

                /** @var list<SourceLine> Deliberately unchecked, as a misbehaving source would return. */
                return $this->lines;
            }
        };
    }
}
