<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Repository;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * @api
 * @use-only
 */
interface FormRepositoryInterface
{
    /**
     * So other contexts can attach their data before save().
     */
    public function add(FormInterface $form): void;

    public function save(FormInterface $form): void;

    /**
     * The caller flushes (the admin through Sulu's flush middleware).
     */
    public function remove(FormInterface $form): void;

    /*
     * The finders below skip trashed forms: they serve the admin, the website and content selection.
     */

    public function findWithStructure(string $uuid): ?FormInterface;

    public function findByUuid(string $uuid): ?FormInterface;

    /**
     * @param list<string> $uuids
     * @return list<FormInterface>
     */
    public function findByUuids(array $uuids): array;

    /**
     * @return list<FormInterface>
     */
    public function findAll(): array;

    /**
     * For restoring it or removing it for good.
     */
    public function findTrashedByUuid(string $uuid): ?FormInterface;

    /**
     * For work that must go on while a form is in the trash, such as retention.
     *
     * @return list<FormInterface>
     */
    public function findAllIncludingTrashed(): array;

    /**
     * Step ids are chosen by the admin, so a new step must not reuse the id of a step of any form.
     */
    public function isStepIdInUse(string $stepUuid): bool;
}
