<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\FormWizardBundle\Domain\Contract\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Infrastructure\FieldType\AsWizardFieldType;

#[AsWizardFieldType]
final class <?= $class_name ?> implements WizardFieldTypeHandlerInterface
{
    public function getKey(): string
    {
        return '<?= $key ?>';
    }

    public function getSymfonyType(): string
    {
        return TextType::class;
    }

    /**
     * Settings the editor fills in for this field in the Sulu admin; they end up in the field config.
     */
    public function getSuluProperties(): array
    {
        return [
            [
                'name' => 'placeholder',
                'type' => 'text_line',
                'meta' => [
                    'title' => 'yiggle_form_wizard.admin.field.text.placeholder',
                ],
                'colspan' => 6,
            ],
        ];
    }

    public function buildSymfonyOptions(array $config): array
    {
        return [
            'required' => (bool) ($config['required'] ?? false),
            'attr' => [
                'placeholder' => (string) ($config['placeholder'] ?? ''),
            ],
        ];
    }

    public function getConstraints(array $config): array
    {
        $constraints = [new Assert\Length(max: 255)];
        if (($config['required'] ?? false) === true) {
            $constraints[] = new Assert\NotBlank();
        }

        return $constraints;
    }

    public function getSupportedConditionOperators(): array
    {
        return [ConditionOperator::Is, ConditionOperator::IsNot, ConditionOperator::IsFilled, ConditionOperator::IsEmpty];
    }

    public function isAllowedInsideRepeatableGroup(): bool
    {
        return true;
    }
}
