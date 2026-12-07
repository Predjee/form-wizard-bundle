<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\OrderLine;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Lines a form kind's order gets from outside the form, such as a shop's cart. Register it with
 * `#[AsOrderLineSource]` for one kind. The bundle prices every line itself, checks it before use and stores it on the
 * order; a line with an item reference reserves its quantity through the host's availability.
 *
 * @api
 */
interface OrderLineSourceInterface
{
    /**
     * The lines for the order of the form, in the order they are listed. Called at most once per request and form.
     *
     * @return list<SourceLine>
     */
    public function lines(WizardFormInterface $form): array;
}
