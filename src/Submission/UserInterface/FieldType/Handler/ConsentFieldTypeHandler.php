<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\IsTrue;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * Consent (GDPR, terms): a checkbox that is never ticked beforehand, with a link to the privacy statement
 * or terms. The moment of consent is the submission date; the answer is stored as "yes".
 *
 * @internal
 */
#[AsWizardFieldType(self::KEY)]
final class ConsentFieldTypeHandler extends AbstractWizardFieldTypeHandler implements FieldTypePresentationInterface
{
    public const string KEY = CoreFieldType::CONSENT;

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::IsChecked, ConditionOperator::IsNotChecked];
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return CheckboxType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'linkUrl',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.consent.link_url',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'linkText',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.form.field.consent.link_text',
                ],
                'colspan' => 6,
            ],
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        return FieldConfig::of($config)->bool('required') ? [new IsTrue()] : [];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $options = [
            'required' => FieldConfig::of($config)->bool('required'),
            // Consent must be an active choice, so never pre-ticked.
            'data' => false,
        ];

        $url = trim(FieldConfig::of($config)->string('linkUrl'));
        if ($url !== '' && preg_match('#^(https?://|/)#i', $url) === 1 && ! str_starts_with($url, '//')) {
            $text = trim(FieldConfig::of($config)->string('linkText')) ?: $url;
            $options['help'] = \sprintf(
                '<a href="%s" target="_blank" rel="noopener">%s</a>',
                htmlspecialchars($url, \ENT_QUOTES | \ENT_HTML5),
                htmlspecialchars($text, \ENT_QUOTES | \ENT_HTML5),
            );
            $options['help_html'] = true;
        }

        return $options;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-lock-check';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_CHOICE;
    }

    #[\Override]
    protected function shouldUseNotBlankForRequired(): bool
    {
        return false;
    }
}
