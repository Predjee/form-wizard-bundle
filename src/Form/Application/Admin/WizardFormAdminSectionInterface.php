<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Adds fields that another context stores (for example the payment setup) to the form admin API, so the form
 * itself does not need to know them.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface WizardFormAdminSectionInterface
{
    public const string TAG = 'yiggle_form_wizard.admin.form_section';

    /**
     * @return array<string, mixed> fields merged into the form resource
     */
    public function read(WizardFormInterface $form): array;

    /**
     * Stores this section's fields from the raw admin payload; the caller flushes.
     *
     * @param array<string, mixed> $payload
     *
     * @throws InvalidWizardDefinition
     */
    public function write(WizardFormInterface $form, array $payload): void;
}
