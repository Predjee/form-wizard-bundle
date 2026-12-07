<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\AsOrderLineSource;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\OrderLineSourceInterface;
use Yiggle\FormWizardBundle\Commerce\Application\OrderLine\SourceLine;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Vat\TaxCategory;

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
