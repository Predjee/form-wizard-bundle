<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Yiggle\FormWizardBundle\Form\Application\OptionSource\AsOptionSource;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\OptionSourceInterface;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\SourceOption;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

#[AsOptionSource(self::KEY)]
final class <?= $class_name ?> implements OptionSourceInterface
{
    public const string KEY = '<?= $key ?>';

    public function label(): string
    {
        return 'app.option_source.<?= $key ?>';
    }

    /**
     * The options in the order offered. A value must never change once submissions use it; the price is in cents.
     */
    public function options(): array
    {
        return [
            new SourceOption('example', 'Example', unitCents: 1250, taxCategory: TaxCategory::Standard),
        ];
    }
}
