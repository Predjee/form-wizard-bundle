<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Infrastructure\Mail\Sulu\Admin;

use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\Hive\Form\Domain\FieldType\EmailAnswerInterface;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;

/**
 * @internal
 */
final readonly class EmailFieldProvider
{
    public function __construct(
        private FormRepositoryInterface $repository,
        private RequestStack $requestStack,
        private FieldTypeRegistryInterface $fieldTypes,
    ) {
    }

    /**
     * @return array<int<0, max>, array<string, string>>
     */
    public function getValues(): array
    {
        $request = $this->requestStack->getMainRequest();
        if (! $request) {
            return [];
        }

        $id = $request->query->get('id');
        if (! $id) {
            return [];
        }

        $wizard = $this->repository->findByUuid($id);
        if (! $wizard) {
            return [];
        }

        $choices = [];

        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();

                if (! $this->fieldTypes->has($field->getType()) || ! $this->fieldTypes->get($field->getType()) instanceof EmailAnswerInterface) {
                    continue;
                }

                $choices[] = [
                    'name' => $field->getName(),
                    'title' => sprintf(
                        '%s (%s)',
                        $field->getLabel() ?: $field->getName(),
                        $field->getName()
                    ),
                ];
            }
        }

        return $choices;
    }
}
