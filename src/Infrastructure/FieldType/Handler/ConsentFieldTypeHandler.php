<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\IsTrue;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;

/**
 * Consent (GDPR, terms): a checkbox that is never ticked beforehand, with a link to the privacy statement
 * or terms. The moment of consent is the submission date; the answer is stored as "yes".
 */
#[AsWizardFieldType]
final class ConsentFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::IsChecked, ConditionOperator::IsNotChecked];
    }

    #[\Override]
    public function getKey(): string
    {
        return 'consent';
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
                    'title' => 'yiggle_form_wizard.admin.field.consent.link_url',
                ],
                'colspan' => 6,
            ],
            [
                'name' => 'linkText',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.consent.link_text',
                ],
                'colspan' => 6,
            ],
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        return (($config['required'] ?? false) === true) ? [new IsTrue()] : [];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        $options = [
            'required' => (bool) ($config['required'] ?? false),
            // Consent must be an active choice, so never pre-ticked.
            'data' => false,
        ];

        $url = \is_string($config['linkUrl'] ?? null) ? trim($config['linkUrl']) : '';
        if ($url !== '' && preg_match('#^(https?://|/)#i', $url) === 1 && ! str_starts_with($url, '//')) {
            $text = \is_string($config['linkText'] ?? null) && trim($config['linkText']) !== '' ? trim($config['linkText']) : $url;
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
    protected function shouldUseNotBlankForRequired(): bool
    {
        return false;
    }
}
