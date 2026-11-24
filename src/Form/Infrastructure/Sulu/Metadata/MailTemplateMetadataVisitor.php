<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataVisitorInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;

/**
 * Adds the template choice to the branding section, only when a developer registered templates.
 *
 * @internal
 */
final readonly class MailTemplateMetadataVisitor implements FormMetadataVisitorInterface
{
    public function __construct(
        private MailTemplateRegistry $templates,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function visitFormMetadata(FormMetadata $formMetadata, string $locale, array $metadataOptions = []): void
    {
        $choices = $this->templates->choices();
        $section = $formMetadata->getItems()['branding'] ?? null;
        if ($formMetadata->getKey() !== 'fw_form_email' || $choices === [] || ! $section instanceof SectionMetadata || isset($section->getItems()['mailTemplate'])) {
            return;
        }

        $values = new OptionMetadata();
        $values->setName('values');
        $values->setType(OptionMetadata::TYPE_COLLECTION);
        foreach ([
            '' => $this->translator->trans('yiggle_form_wizard.admin.email.template_default', [], 'admin', $locale),
        ] + $choices as $name => $label) {
            $option = new OptionMetadata();
            $option->setName((string) $name);
            $option->setTitle($label, $locale);
            $values->addValueOption($option);
        }

        $field = new FieldMetadata('mailTemplate');
        $field->setType('single_select');
        $field->setColSpan(6);
        $field->setLabel($this->translator->trans('yiggle_form_wizard.admin.email.template', [], 'admin', $locale), $locale);
        $field->addOption($values);
        $section->addItem($field);
    }
}
