<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Controller;

use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardFormAdminController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardSubmissionExportController;

final class TestAdminControllerFactory
{
    public static function createFormController(): WizardFormAdminController
    {
        return new \ReflectionClass(WizardFormAdminController::class)->newInstanceWithoutConstructor();
    }

    public static function createExportController(): WizardSubmissionExportController
    {
        return new \ReflectionClass(WizardSubmissionExportController::class)->newInstanceWithoutConstructor();
    }
}
