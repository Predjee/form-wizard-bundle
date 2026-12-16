<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\OrderLine;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Such as a shop's cart. The bundle prices every line itself, checks it before use and stores it on the order; a line
 * with an item reference reserves its quantity through the host's availability.
 *
 * @api
 */
interface OrderLineSourceInterface
{
    /**
     * Called at most once per request and form.
     *
     * @return list<SourceLine>
     */
    public function lines(FormInterface $form): array;
}
