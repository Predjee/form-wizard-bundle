<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Yiggle\Hive\Form\Application\OptionSource\AsOptionSource;
use Yiggle\Hive\Form\Application\OptionSource\OptionSourceInterface;
use Yiggle\Hive\Form\Application\OptionSource\SourceOption;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

#[AsOptionSource(self::KEY)]
final class <?= $class_name ?> implements OptionSourceInterface
{
    public const string KEY = '<?= $key ?>';

    public function label(): string
    {
        return 'app.option_source.<?= $key ?>';
    }

    /**
     * The options in the order offered. A value must never change once submissions use it; the price is in minor units.
     */
    public function options(): array
    {
        return [
            new SourceOption('example', 'Example', unitMinor: 1250, taxCategory: TaxCategory::Standard),
        ];
    }
}
