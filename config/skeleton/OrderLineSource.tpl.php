<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\AsOrderLineSource;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\SourceLine;
use Yiggle\Hive\Shared\Domain\Tax\TaxCategory;

#[AsOrderLineSource(self::KEY, kind: '<?= $kind ?>')]
final class <?= $class_name ?> implements OrderLineSourceInterface
{
    public const string KEY = '<?= $key ?>';

    /**
     * The lines for the order, such as the visitor's cart. Prices are in cents and include VAT; the bundle works out
     * the totals itself.
     */
    public function lines(WizardFormInterface $form): array
    {
        return [
            new SourceLine('Example', quantity: 1, unitCents: 1250, taxCategory: TaxCategory::Standard),
        ];
    }
}
