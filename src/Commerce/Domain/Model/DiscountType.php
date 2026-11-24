<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

enum DiscountType: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';
}
