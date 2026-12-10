<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\FormDefinitionRecord;
use Yiggle\Hive\Submission\Domain\Repository\FormDefinitionRecordsInterface;

/**
 * @internal
 */
final readonly class FormDefinitionRecords implements FormDefinitionRecordsInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    #[\Override]
    public function current(FormInterface $form): FormDefinitionRecord
    {
        $definition = FormDefinition::of($form);
        $hash = $definition->hash();

        $stored = $this->entityManager->find(FormDefinitionRecord::class, $hash);
        if ($stored instanceof FormDefinitionRecord) {
            return $stored;
        }

        // Stored outside the unit of work: two visitors of a changed form may store the same content at once, and a
        // failed flush would close the entity manager.
        try {
            $this->entityManager->getConnection()->insert('hive_form_definitions', [
                'hash' => $hash,
                'form_uuid' => $definition->formUuid,
                'definition' => $definition->toArray(),
                'reconstructed' => false,
                'created_at' => $this->clock->now(),
            ], [
                'definition' => Types::JSON,
                'reconstructed' => Types::BOOLEAN,
                'created_at' => Types::DATETIME_IMMUTABLE,
            ]);
        } catch (UniqueConstraintViolationException) {
        }

        $record = $this->entityManager->find(FormDefinitionRecord::class, $hash);
        if (! $record instanceof FormDefinitionRecord) {
            throw new \LogicException(\sprintf('The definition %s of form %s was not stored.', $hash, $definition->formUuid));
        }

        return $record;
    }
}
