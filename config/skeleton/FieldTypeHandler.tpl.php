<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints as Assert;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\FieldType\AsFieldType;
use Yiggle\Hive\Form\Domain\FieldType\FieldValueKind;
use Yiggle\Hive\Submission\UserInterface\FieldType\WebsiteFieldTypeInterface;

#[AsFieldType(self::KEY)]
final class <?= $class_name ?> implements FieldTypeHandlerInterface, WebsiteFieldTypeInterface
{
    public const string KEY = '<?= $key ?>';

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
                    'title' => 'yiggle_hive.form.field.text.placeholder',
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

    public function takesAnswers(): bool
    {
        return true;
    }

    public function getValueKind(): FieldValueKind
    {
        return FieldValueKind::Text;
    }

    public function getFieldRoles(): array
    {
        return [];
    }

    public function getAdminIcon(): string
    {
        return 'su-pen';
    }

    public function getAdminCategory(): string
    {
        return self::CATEGORY_BASIC;
    }
}
