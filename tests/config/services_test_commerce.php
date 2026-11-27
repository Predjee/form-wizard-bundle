<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentMailsAdminSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentSettingsAdminSection;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\PaymentSubmissionDetailContributor;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin\DiscountCodeAdminController;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAdminSectionInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Payment\TestPaymentProvider;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(TestPaymentProvider::class)
        ->tag(AsPaymentProvider::TAG, [
            'alias' => 'test',
        ]);

    // The test kernel runs with enable_sulu off, so nothing discovers the interface's #[AutoconfigureTag].
    $services->set(PaymentSettingsAdminSection::class)
        ->tag(WizardFormAdminSectionInterface::TAG);
    $services->set(PaymentMailsAdminSection::class)
        ->tag(WizardFormAdminSectionInterface::TAG);
    $services->set(PaymentSubmissionDetailContributor::class)
        ->tag(SubmissionDetailContributorInterface::TAG);

    $services->load(
        'Yiggle\\FormWizardBundle\\Commerce\\Application\\Admin\\MessageHandler\\',
        '../../src/Commerce/Application/Admin/MessageHandler/'
    );

    $services->set(DiscountCodeAdminController::class)
        ->tag('controller.service_arguments');
};
