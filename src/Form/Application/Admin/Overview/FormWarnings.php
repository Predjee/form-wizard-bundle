<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Overview;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Validation\WizardDefinitionValidator;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The form's own warnings: draft, nothing to fill in, problems in the steps, mail to the organisation without
 * receivers and a closing date in the past.
 *
 * @internal
 */
final readonly class FormWarnings implements FormOverviewWarningsInterface
{
    private const string PREFIX = 'yiggle_form_wizard.form.overview.warnings.';

    public function __construct(
        private WizardDefinitionValidator $validator,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    #[\Override]
    public function warnings(WizardFormInterface $form): array
    {
        $warnings = [];
        if (! $form->isPublished()) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'draft', FormSettingsTab::SETTINGS, 'form.general');
        }

        if ($form->getOrderedSteps() === []) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'no_steps', FormOverview::STEPS_TAB);
        } else {
            $problems = \count($this->validator->stepProblems($form));
            if ($problems > 0) {
                $warnings[] = new OverviewWarning(self::PREFIX . 'step_problems', FormOverview::STEPS_TAB, parameters: [
                    'count' => $problems,
                ]);
            }
        }

        $mail = $form->getMailSettings();
        if (! $mail->isDisableAdminMails() && $mail->getReceivers() === []) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'no_receivers', FormSettingsTab::EMAILS, 'mail.admin_mail');
        }

        $openUntil = $form->getAvailabilitySettings()->getOpenUntil();
        if ($openUntil !== null && $openUntil < $this->clock->now()) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'closed', FormSettingsTab::SETTINGS, 'form.registering');
        }

        return $warnings;
    }
}
