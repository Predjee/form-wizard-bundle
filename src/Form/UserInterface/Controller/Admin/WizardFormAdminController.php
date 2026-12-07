<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\UserInterface\Controller\Admin;

use Sulu\Component\Rest\Exception\ReferencingResourcesFoundExceptionInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminKeys;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Admin\FormReferencesInterface;
use Yiggle\Hive\Form\Application\Admin\Message\CreateWizardFormMessage;
use Yiggle\Hive\Form\Application\Admin\Message\ModifyWizardFormMessage;
use Yiggle\Hive\Form\Application\Admin\Message\RemoveWizardFormMessage;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsAccessDenied;
use Yiggle\Hive\Form\Application\Admin\WizardFormAggregateInput;
use Yiggle\Hive\Form\Application\Admin\WizardFormListColumns;
use Yiggle\Hive\Form\Application\Admin\WizardFormNotFound;
use Yiggle\Hive\Form\Application\Admin\WizardFormRevisionConflict;
use Yiggle\Hive\Form\Application\Kind\DefaultFormKind;
use Yiggle\Hive\Form\Application\Kind\FormKindRegistry;
use Yiggle\Hive\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\Hive\Form\UserInterface\Admin\Resource\WizardFormResource;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Shared\Application\Check\Misconfiguration;

/**
 * Writes go as messages over `sulu_message_bus`, like Sulu's own admin controllers (ADR 003).
 *
 * @internal
 */
#[Route('/admin/api/hive/forms')]
final class WizardFormAdminController extends AbstractController implements SecuredControllerInterface
{
    use HandlesSynchronously;

    /**
     * @param class-string<WizardFormInterface> $formClass
     */
    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        #[Autowire(service: 'yiggle_hive.admin.lists')]
        private readonly FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private readonly DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private readonly RestHelperInterface $restHelper,
        private readonly FormSettingsSections $sections,
        private readonly WizardFormListColumns $columns,
        #[Autowire(param: 'yiggle_hive.model.form.class')]
        private readonly string $formClass,
        private readonly FormReferencesInterface $references,
        private readonly TranslatorInterface $translator,
        private readonly FormAccessInterface $formAccess,
        private readonly FormKindRegistry $kinds = new FormKindRegistry(),
    ) {
        $this->messageBus = $messageBus;
    }

    /**
     * Lists the forms of one kind (`?kind=`), the bundle's own forms by default; `?editable=1` leaves out forms the
     * editor may only view, for pickers that link something to a form.
     */
    #[Route('', name: 'hive_forms_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $kind = $request->query->getString('kind', DefaultFormKind::KEY);
        if (! $this->kinds->has($kind)) {
            return $this->json([
                'message' => \sprintf('There is no form kind "%s".', $kind),
            ], 400);
        }

        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors(FormAdminKeys::LIST_KEY)
            ?? throw Misconfiguration::missingListMetadata(FormAdminKeys::LIST_KEY);
        $listBuilder = $this->listBuilderFactory->create($this->formClass);
        /** @phpstan-ignore-next-line */
        $listBuilder->setIdField($fieldDescriptors['id']);
        // Trashed forms stay in the table until the trash item is removed (ADR 004).
        $listBuilder->where($fieldDescriptors['trashedAt'], null);
        $listBuilder->where($fieldDescriptors['kind'], $kind);
        $denied = $this->formAccess->deniedFormUuids(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW);
        if ($request->query->getBoolean('editable')) {
            $denied = array_values(array_unique([...$denied, ...$this->formAccess->deniedFormUuids(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::EDIT)]));
        }
        if ($denied !== []) {
            $listBuilder->notIn($fieldDescriptors['id'], $denied);
        }

        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        $representation = new PaginatedRepresentation(
            array_map($this->withColumns(...), $listBuilder->execute()),
            'hive_forms',
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $listBuilder->count(),
        );

        return $this->json($representation->toArray());
    }

    /**
     * Named for SuluSecurityListener to map POST requests to the ADD permission.
     */
    #[Route('', name: 'hive_forms_create', methods: ['POST'])]
    public function postAction(Request $request, #[MapRequestPayload] WizardFormAggregateInput $input): JsonResponse
    {
        try {
            $form = $this->write(new CreateWizardFormMessage($input, $request->toArray(), $request->query->getString('kind', DefaultFormKind::KEY)));
        } catch (InvalidWizardDefinition $exception) {
            return $this->invalid($request, $exception);
        }

        return $this->json($this->resource($form), 201);
    }

    #[Route('/{id}', name: 'hive_forms_detail', methods: ['GET'])]
    public function getOne(string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findWithStructure($id);
        if (! $form) {
            return $this->json([
                'message' => 'Not found',
            ], 404);
        }

        return $this->json($this->resource($form));
    }

    #[Route('/{id}', name: 'hive_forms_update', methods: ['PUT'])]
    public function update(Request $request, string $id, #[MapRequestPayload] WizardFormAggregateInput $input): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::EDIT) || throw new AccessDeniedHttpException();
        try {
            $form = $this->write(new ModifyWizardFormMessage($id, $input, $request->toArray()));
        } catch (WizardFormNotFound) {
            return $this->json([
                'message' => 'Not found',
            ], 404);
        } catch (WizardFormRevisionConflict) {
            return $this->conflict($request);
        } catch (InvalidWizardDefinition $exception) {
            return $this->invalid($request, $exception);
        }

        return $this->json($this->resource($form));
    }

    /**
     * A form still embedded in pages answers 409 with Sulu's referencing resources payload, which the admin turns into
     * its "delete anyway?" dialog; that dialog repeats the request with `force=true` (ADR 004).
     */
    #[Route('/{id}', name: 'hive_forms_delete', methods: ['DELETE'])]
    public function delete(Request $request, string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::DELETE) || throw new AccessDeniedHttpException();
        if (! $request->query->getBoolean('force')) {
            $referencing = $this->references->referencingResources($id);
            if ($referencing !== []) {
                return $this->json([
                    'code' => ReferencingResourcesFoundExceptionInterface::EXCEPTION_CODE_REFERENCING_RESOURCES_FOUND,
                    'message' => \sprintf('Found %d referencing resources.', \count($referencing)),
                    'resource' => [
                        'id' => $id,
                        'resourceKey' => FormAdminKeys::RESOURCE_KEY,
                        'title' => $this->forms->findByUuid($id)?->getTitle(),
                    ],
                    'referencingResources' => $referencing,
                    'referencingResourcesCount' => \count($referencing),
                ], 409);
            }
        }

        $this->handleSynchronously(new Envelope(new RemoveWizardFormMessage($id), [new EnableFlushStamp()]));

        return $this->json(null, 204);
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return FormAdminPermissions::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    /**
     * Sulu's middleware rethrows handler exceptions unwrapped and flushes once the handler succeeded.
     */
    private function resource(WizardFormInterface $form): WizardFormResource
    {
        return WizardFormResource::fromEntity($form, $this->sections->read($form), $this->sections->readOnly(), $this->sections->hidden(), $this->sections->summaries($form));
    }

    private function write(CreateWizardFormMessage|ModifyWizardFormMessage $message): WizardFormInterface
    {
        try {
            $form = $this->handleSynchronously(new Envelope($message, [new EnableFlushStamp()]));
        } catch (SettingsAccessDenied $exception) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }
        if (! $form instanceof WizardFormInterface) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the form.', $message::class));
        }

        return $form;
    }

    private function invalid(Request $request, InvalidWizardDefinition $exception): JsonResponse
    {
        $message = $exception->property === null
            ? $exception->getMessage()
            : $this->translator->trans($exception->getMessage(), [], 'admin', $request->getLocale());

        // Sulu's form view shows `detail` in its toolbar error; `message` stays for existing API clients. The visual
        // builder uses `location` to point to the step or field, `property` names the form setting.
        return $this->json(array_filter([
            'message' => $message,
            'detail' => $message,
            'location' => $exception->location(),
            'property' => $exception->property,
        ], static fn (mixed $value): bool => $value !== null), 422);
    }

    /**
     * Not Sulu's "has changed" code 1102: its dialog offers to overwrite the other editor's changes.
     */
    private function conflict(Request $request): JsonResponse
    {
        $message = $this->translator->trans('yiggle_hive.form.revision_conflict', [], 'admin', $request->getLocale());

        return $this->json([
            'message' => $message,
            'detail' => $message,
        ], 409);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function withColumns(array $row): array
    {
        $form = \is_string($row['id'] ?? null) ? $this->forms->findByUuid($row['id']) : null;

        return $form === null ? $row : [...$row, ...$this->columns->for($form)];
    }
}
