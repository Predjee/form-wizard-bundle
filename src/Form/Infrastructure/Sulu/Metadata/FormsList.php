<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * @internal
 */
final readonly class FormsList implements AdminListInterface
{
    /**
     * @param class-string<WizardFormInterface> $formClass
     */
    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.model.form.class')]
        private string $formClass,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return FormAdminKeys::LIST_KEY;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $list->entity($this->formClass);
        $list->column('id', 'yiggle_form_wizard.admin.id')->entityField('uuid');
        $list->column('title', 'yiggle_form_wizard.form.title')->visible()->searchable();
        $list->column('places', 'yiggle_form_wizard.form.places')->visible()->notSortable()
            ->entityField('availabilitySettings.maxRegistrations');
        $list->column('status', 'yiggle_form_wizard.form.status')->visible()->shrink()->entityField('published');
        // Only for the filter on trashed forms (ADR 004).
        $list->column('trashedAt')->neverVisible();
        // Only for the filter on the form kind (FW-992).
        $list->column('kind')->neverVisible();
    }
}
