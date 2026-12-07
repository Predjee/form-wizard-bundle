<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension;

use Yiggle\FormWizardBundle\Form\Application\OptionSource\AsOptionSource;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\OptionSourceInterface;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\SourceOption;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

/**
 * A catalogue of workshop sessions built on `@api` types only, as a host or the shop bridge would (FW-992).
 */
#[AsOptionSource(self::KEY)]
final class WorkshopOptionSource implements OptionSourceInterface
{
    public const string KEY = 'workshops';

    public const string ITEM_PREFIX = 'workshop:';

    #[\Override]
    public function label(): string
    {
        return 'Workshops';
    }

    #[\Override]
    public function options(): array
    {
        return [
            new SourceOption('morning', 'Morning <b>session</b>', 2500, TaxCategory::Reduced, self::ITEM_PREFIX . 'morning'),
            new SourceOption('evening', 'Evening session', 3000, itemReference: self::ITEM_PREFIX . 'evening'),
        ];
    }
}
