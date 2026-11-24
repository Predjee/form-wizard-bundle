<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Model\Discount;

enum DiscountType: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';
}
