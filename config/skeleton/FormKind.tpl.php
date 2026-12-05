<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Yiggle\FormWizardBundle\Form\Application\Kind\AsFormKind;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindInterface;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindNavigation;

#[AsFormKind(self::KEY)]
final class <?= $class_name ?> implements FormKindInterface
{
    public const string KEY = '<?= $key ?>';

    public function label(): string
    {
        return 'app.form_kind.<?= $key ?>';
    }

    /**
     * The field types the builder offers; null offers all of them.
     */
    public function fieldTypes(): ?array
    {
        return null;
    }

    /**
     * Steps a new form starts with and keeps, e.g. `new RequiredStep('details', 'Your details')`. A step's key must
     * never change once forms exist.
     */
    public function requiredSteps(): array
    {
        return [];
    }

    /**
     * Its own menu item in the admin; return null to keep the forms out of the menu.
     */
    public function navigation(): ?FormKindNavigation
    {
        return new FormKindNavigation('app.form_kind.<?= $key ?>', 'su-list-check');
    }
}
