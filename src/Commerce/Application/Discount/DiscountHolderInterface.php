<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

/**
 * Who is filling in the form, so a visitor who submits again (after a full option, say) keeps the code they hold.
 *
 * @internal
 */
interface DiscountHolderInterface
{
    /**
     * The same id for the same visitor; at most 36 characters.
     */
    public function id(): string;
}
