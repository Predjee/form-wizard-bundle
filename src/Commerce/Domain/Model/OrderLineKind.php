<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Model;

/**
 * @api
 */
enum OrderLineKind: string
{
    case Item = 'item';
    case Discount = 'discount';
}
