<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Trash;

use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormTrashInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Stores the form as a Sulu trash item; {@see WizardFormTrashItemHandler} restores or removes it.
 *
 * @internal
 */
final readonly class SuluFormTrash implements FormTrashInterface
{
    public function __construct(
        private TrashManagerInterface $trash,
    ) {
    }

    #[\Override]
    public function store(WizardFormInterface $form): void
    {
        $this->trash->store(FormAdminKeys::RESOURCE_KEY, $form);
    }
}
