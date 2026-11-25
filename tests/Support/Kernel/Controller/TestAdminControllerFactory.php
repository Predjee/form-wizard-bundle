<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller;

use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\WizardSubmissionExportController;

final class TestAdminControllerFactory
{
    public static function createExportController(): WizardSubmissionExportController
    {
        return new \ReflectionClass(WizardSubmissionExportController::class)->newInstanceWithoutConstructor();
    }
}
