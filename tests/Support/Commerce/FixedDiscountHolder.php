<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Commerce;

use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountHolderInterface;

final class FixedDiscountHolder implements DiscountHolderInterface
{
    public function __construct(
        public string $id = 'visitor-a',
    ) {
    }

    #[\Override]
    public function id(): string
    {
        return $this->id;
    }
}
