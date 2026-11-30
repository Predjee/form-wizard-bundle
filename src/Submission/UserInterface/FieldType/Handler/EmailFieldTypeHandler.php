<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler;

use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\CoreFieldType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FieldTypePresentationInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\FieldConfig;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * @internal Built-in field type handler.
 */
#[AsWizardFieldType(self::KEY)]
final class EmailFieldTypeHandler extends AbstractWizardFieldTypeHandler implements PrefillableFieldTypeInterface, FieldTypePresentationInterface
{
    public const string KEY = CoreFieldType::EMAIL;

    public function __construct(
        private readonly TranslatorInterface $translator
    ) {
    }

    #[\Override]
    public function getSymfonyType(): string
    {
        return EmailType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [
            ...$this->commonSuluTextProps('yiggle_form_wizard.form.field.email'),
        ];
    }

    #[\Override]
    public function getConstraints(array $config): array
    {
        $constraints = parent::getConstraints($config);
        $constraints[] = new Assert\Email(message: $this->translator->trans('yiggle_form_wizard.form.validation.email_format', [], 'yiggle_form_wizard'));
        return $constraints;
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [
            'required' => FieldConfig::of($config)->bool('required'),
            'attr' => [
                'placeholder' => FieldConfig::of($config)->string('placeholder'),
                'inputmode' => 'email',
                'autocomplete' => 'email',
            ],
            'help' => FieldConfig::of($config)->nullableString('help'),
        ];
    }

    #[\Override]
    public function getSupportedConditionOperators(): array
    {
        return [...parent::getSupportedConditionOperators(), ConditionOperator::Contains];
    }

    #[\Override]
    public function prefillValue(array $config, string $raw): mixed
    {
        $value = $this->prefillText($raw);

        return $value !== null && filter_var($value, \FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    #[\Override]
    public function getAdminIcon(): string
    {
        return 'su-envelope';
    }

    #[\Override]
    public function getAdminCategory(): string
    {
        return self::CATEGORY_BASIC;
    }

    /**
     * @return positive-int
     */
    #[\Override]
    protected function maxLength(): int
    {
        return 254;
    }
}
