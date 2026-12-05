<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Availability;

use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;

/**
 * Fewer units of the item are left than a submission asks for.
 *
 * @api
 */
final class ItemUnavailable extends \RuntimeException
{
    public function __construct(
        public readonly ItemReference $item,
        public readonly int $requested,
        public readonly int $left,
    ) {
        parent::__construct(\sprintf('Only %d of "%s" left, %d asked.', $left, $item->value, $requested));
    }
}
