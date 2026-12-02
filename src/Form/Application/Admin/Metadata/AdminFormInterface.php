<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Metadata;

/**
 * An admin form that is not a settings tab, such as a detail or add form (ADR 016). The bundle serves every form
 * it owns from these; replace or remove a bundle form by decorating its service. Services implementing it are
 * tagged automatically when autoconfigured.
 *
 * @api
 */
interface AdminFormInterface
{
    public const string TAG = 'yiggle_form_wizard.admin.form';

    /**
     * The Sulu form key the admin asks for. Static, so duplicates are found when the container is compiled.
     */
    public static function key(): string;

    public function build(AdminFormBuilder $form): void;
}
