<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Controller;

use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardFormAdminController;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller\WizardSubmissionExportController;

final class TestAdminControllerFactory
{
    public static function createFormController(): WizardFormAdminController
    {
        $controller = new \ReflectionClass(WizardFormAdminController::class)->newInstanceWithoutConstructor();
        \assert($controller instanceof WizardFormAdminController);

        return $controller;
    }

    public static function createExportController(): WizardSubmissionExportController
    {
        $controller = new \ReflectionClass(WizardSubmissionExportController::class)->newInstanceWithoutConstructor();
        \assert($controller instanceof WizardSubmissionExportController);

        return $controller;
    }
}
