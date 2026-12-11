<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Sulu\Admin;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;

/**
 * Choices for what one place of a form is: a registration, or every row of one of its repeatable groups.
 *
 * @internal
 */
final readonly class PlaceUnitValuesProvider
{
    public const string REGISTRATION = 'registration';

    public function __construct(
        private FormRepositoryInterface $forms,
        private RequestStack $requestStack,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<array{name: string, title: string}>
     */
    public function getValues(): array
    {
        $values = [[
            'name' => self::REGISTRATION,
            'title' => $this->translator->trans('yiggle_hive.form.place_unit_registration', [], 'admin'),
        ]];
        $id = $this->requestStack->getMainRequest()?->query->get('id');
        $form = \is_string($id) && $id !== '' ? $this->forms->findByUuid($id) : null;
        if ($form === null) {
            return $values;
        }

        foreach (self::groups($form) as $name => $label) {
            $values[] = [
                'name' => $name,
                'title' => $this->translator->trans('yiggle_hive.form.place_unit_row', [
                    '%group%' => $label,
                ], 'admin'),
            ];
        }

        return $values;
    }

    /**
     * The form's repeatable groups that have fields to repeat, by name with their label.
     *
     * @return array<string, string>
     */
    public static function groups(FormInterface $form): array
    {
        $groups = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $rows = $field->getConfig()['rowFields'] ?? null;
                if (\is_array($rows) && $rows !== []) {
                    $groups[$field->getName()] = trim($field->getLabel()) !== '' ? $field->getLabel() : $field->getName();
                }
            }
        }

        return $groups;
    }
}
