<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\UserInterface\Admin\List;

use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Admin\WizardFormListColumns;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\Hive\Shared\Application\Check\Misconfiguration;

/**
 * One page of the forms list: Sulu's list builder over the forms of one kind the editor may see, with the columns
 * other contexts add per form.
 *
 * @internal
 */
final readonly class FormList
{
    /**
     * @param class-string<WizardFormInterface> $formClass
     */
    public function __construct(
        #[Autowire(service: 'yiggle_hive.admin.lists')]
        private FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private RestHelperInterface $restHelper,
        #[Autowire(param: 'yiggle_hive.model.form.class')]
        private string $formClass,
        private FormAccessInterface $formAccess,
        private WizardFormRepositoryInterface $forms,
        private WizardFormListColumns $columns,
    ) {
    }

    /**
     * @param bool $editable leave out the forms the editor may only view
     *
     * @return array<string, mixed>
     */
    public function page(string $kind, bool $editable): array
    {
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors(FormAdminKeys::LIST_KEY)
            ?? throw Misconfiguration::missingListMetadata(FormAdminKeys::LIST_KEY);
        $id = $fieldDescriptors['id'] ?? null;
        if (! $id instanceof DoctrineFieldDescriptorInterface) {
            throw Misconfiguration::missingListMetadata(FormAdminKeys::LIST_KEY);
        }
        $listBuilder = $this->listBuilderFactory->create($this->formClass);
        $listBuilder->setIdField($id);
        // Trashed forms stay in the table until the trash item is removed.
        $listBuilder->where($fieldDescriptors['trashedAt'], null);
        $listBuilder->where($fieldDescriptors['kind'], $kind);
        $denied = $this->formAccess->deniedFormUuids(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW);
        if ($editable) {
            $denied = array_values(array_unique([...$denied, ...$this->formAccess->deniedFormUuids(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::EDIT)]));
        }
        if ($denied !== []) {
            $listBuilder->notIn($id, $denied);
        }
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        $representation = new PaginatedRepresentation(
            $this->withColumns($listBuilder->execute()),
            'hive_forms',
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $listBuilder->count(),
        );

        return $representation->toArray();
    }

    /**
     * @param array<mixed> $rows
     *
     * @return list<mixed>
     */
    private function withColumns(array $rows): array
    {
        $ids = array_values(array_filter(array_map(static fn (mixed $row): mixed => \is_array($row) ? ($row['id'] ?? null) : null, $rows), \is_string(...)));
        $forms = [];
        foreach ($ids === [] ? [] : $this->forms->findByUuids($ids) as $form) {
            $forms[$form->getUuid()] = $form;
        }

        return array_map(function (mixed $row) use ($forms): mixed {
            $form = \is_array($row) && \is_string($row['id'] ?? null) ? ($forms[$row['id']] ?? null) : null;

            return $form === null ? $row : [...$row, ...$this->columns->for($form)];
        }, array_values($rows));
    }
}
