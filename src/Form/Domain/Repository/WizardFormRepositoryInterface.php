<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Repository;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * @api
 */
interface WizardFormRepositoryInterface
{
    /**
     * Registers a new form without writing it, so other contexts can attach their data before save().
     */
    public function add(WizardFormInterface $wizardForm): void;

    /**
     * Registers and writes the form immediately.
     */
    public function save(WizardFormInterface $wizardForm): void;

    /**
     * Marks the form for removal without writing; the caller flushes (the admin through Sulu's flush middleware).
     */
    public function remove(WizardFormInterface $wizardForm): void;

    public function findWithStructure(string $uuid): ?WizardFormInterface;

    public function findByUuid(string $uuid): ?WizardFormInterface;

    /**
     * @param list<string> $uuids
     * @return list<WizardFormInterface>
     */
    public function findByUuids(array $uuids): array;

    /**
     * @return list<WizardFormInterface>
     */
    public function findAll(): array;

    /**
     * Step ids are chosen by the admin, so a new step must not reuse the id of a step of any form.
     */
    public function isStepIdInUse(string $stepUuid): bool;
}
