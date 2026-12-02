<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Metadata;

/**
 * The columns of one admin list (ADR 016). The bundle serves every list it owns from these; replace or remove a
 * bundle list by decorating its service. Services implementing it are tagged automatically when autoconfigured.
 *
 * @api
 */
interface AdminListInterface
{
    public const string TAG = 'yiggle_form_wizard.admin.list';

    /**
     * The Sulu list key the admin asks for. Static, so duplicates are found when the container is compiled.
     */
    public static function key(): string;

    public function build(AdminListBuilder $list): void;
}
