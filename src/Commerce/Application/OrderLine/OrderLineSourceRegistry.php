<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Application\OrderLine;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * The checked lines the order line sources of a form's kind add to its order. A source that fails, returns something
 * else than {@see SourceLine}s or a line in another currency adds nothing, so a misbehaving cart cannot reach an
 * order.
 *
 * @internal
 */
final class OrderLineSourceRegistry implements ResetInterface
{
    public const string KINDS_PARAMETER = 'yiggle_hive.order_line_source_kinds';

    /**
     * @var array<string, array<string, list<SourceLine>>>
     */
    private array $lines = [];

    /**
     * @param ServiceProviderInterface<OrderLineSourceInterface> $sources
     * @param array<string, string> $kinds form kind by source key
     */
    public function __construct(
        #[AutowireLocator(AsOrderLineSource::TAG, indexAttribute: 'key')]
        private readonly ServiceProviderInterface $sources = new ServiceLocator([]),
        #[Autowire(param: self::KINDS_PARAMETER)]
        private readonly array $kinds = [],
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Whether a source adds lines to the orders of forms of this kind.
     */
    public function servesKind(string $kind): bool
    {
        foreach ($this->kinds as $key => $sourceKind) {
            if ($sourceKind === $kind && $this->sources->has($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lines by source key, for a form whose order is in the currency.
     *
     * @return array<string, list<SourceLine>>
     */
    public function linesFor(WizardFormInterface $form, string $currency): array
    {
        return $this->lines[$form->getUuid() . '|' . $currency] ??= $this->load($form, $currency);
    }

    #[\Override]
    public function reset(): void
    {
        $this->lines = [];
    }

    /**
     * @return array<string, list<SourceLine>>
     */
    private function load(WizardFormInterface $form, string $currency): array
    {
        $lines = [];
        foreach ($this->kinds as $key => $kind) {
            if ($kind !== $form->getKind() || ! $this->sources->has($key)) {
                continue;
            }
            $sourceLines = $this->linesOf($key, $form, $currency);
            if ($sourceLines !== []) {
                $lines[$key] = $sourceLines;
            }
        }

        return $lines;
    }

    /**
     * @return list<SourceLine>
     */
    private function linesOf(string $key, WizardFormInterface $form, string $currency): array
    {
        try {
            $lines = $this->sources->get($key)->lines($form);
        } catch (\Throwable $exception) {
            $this->logger->error('Order line source "{source}" failed; it adds no lines to the order.', [
                'source' => $key,
                'exception' => $exception,
            ]);

            return [];
        }

        foreach ($lines as $line) {
            // The interface promises SourceLines, but a source is host code and PHP does not check list contents.
            if (! $line instanceof SourceLine || ($line->currency !== null && $line->currency !== $currency)) {
                $this->logger->error('Order line source "{source}" returned a line that is not a SourceLine or in another currency than {currency}; it adds no lines to the order.', [
                    'source' => $key,
                    'currency' => $currency,
                ]);

                return [];
            }
        }

        return array_values($lines);
    }
}
