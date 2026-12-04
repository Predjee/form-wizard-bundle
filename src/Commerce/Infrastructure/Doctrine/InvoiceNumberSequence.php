<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Gap-free numbers per series and year in `fw_invoice_sequences`. Raising the counter takes the row lock first, so
 * a second transaction waits until the first commits or rolls back; a rollback gives the number back.
 *
 * @internal
 */
final readonly class InvoiceNumberSequence
{
    private const int PREPARE_ATTEMPTS = 3;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Creates the row of a new series or year; run it before the transaction that takes a number. Requests that
     * create the same row at the same moment may collide; the row exists afterwards either way.
     */
    public function prepare(string $series, int $year): void
    {
        for ($attempt = 1; $attempt <= self::PREPARE_ATTEMPTS; ++$attempt) {
            if ($this->exists($series, $year)) {
                return;
            }
            try {
                $this->connection->executeStatement(
                    'INSERT INTO fw_invoice_sequences (series, number_year, last_number) VALUES (?, ?, 0)',
                    [$series, $year],
                );

                return;
            } catch (UniqueConstraintViolationException|DeadlockException) {
                // Another request created the row first; the next check finds it.
            }
        }
    }

    /**
     * Must run inside the transaction that stores the document numbered with it.
     */
    public function next(string $series, int $year): int
    {
        if (! $this->connection->isTransactionActive()) {
            throw new \LogicException('An invoice number is only taken inside the transaction that stores the invoice.');
        }
        $updated = $this->connection->executeStatement(
            'UPDATE fw_invoice_sequences SET last_number = last_number + 1 WHERE series = ? AND number_year = ?',
            [$series, $year],
        );
        if ($updated !== 1) {
            throw new \LogicException(\sprintf('The invoice number series "%s" for %d is not prepared.', $series, $year));
        }

        return (int) $this->connection->fetchOne(
            'SELECT last_number FROM fw_invoice_sequences WHERE series = ? AND number_year = ?',
            [$series, $year],
        );
    }

    private function exists(string $series, int $year): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM fw_invoice_sequences WHERE series = ? AND number_year = ?',
            [$series, $year],
        ) !== false;
    }
}
