<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\UserInterface\Controller\Admin;

use Sulu\Component\Rest\Exception\ReferencingResourcesFoundExceptionInterface;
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
use Yiggle\Hive\Form\Application\Admin\FormAggregateInput;
use Yiggle\Hive\Form\Application\Admin\FormNotFound;
use Yiggle\Hive\Form\Application\Admin\FormReferencesInterface;
use Yiggle\Hive\Form\Application\Admin\FormRevisionConflict;
use Yiggle\Hive\Form\Application\Admin\Message\CreateFormMessage;
use Yiggle\Hive\Form\Application\Admin\Message\ModifyFormMessage;
use Yiggle\Hive\Form\Application\Admin\Message\RemoveFormMessage;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsAccessDenied;
use Yiggle\Hive\Form\Application\Kind\DefaultFormKind;
use Yiggle\Hive\Form\Application\Kind\FormKindRegistry;
use Yiggle\Hive\Form\Application\Validation\InvalidFormDefinition;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Form\UserInterface\Admin\List\FormList;
use Yiggle\Hive\Form\UserInterface\Admin\Resource\FormResource;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;

/**
 * Writes go as messages over `sulu_message_bus`, like Sulu's own admin controllers.
 *
 * @internal
 */
#[Route('/admin/api/hive/forms')]
final class FormAdminController extends AbstractController implements SecuredControllerInterface
{
    use HandlesSynchronously;

    public function __construct(
        private readonly FormRepositoryInterface $forms,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        private readonly FormSettingsSections $sections,
        private readonly FormList $list,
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

        return $this->json($this->list->page($kind, $request->query->getBoolean('editable')));
    }

    /**
     * Named for SuluSecurityListener to map POST requests to the ADD permission.
     */
    #[Route('', name: 'hive_forms_create', methods: ['POST'])]
    public function postAction(Request $request, #[MapRequestPayload] FormAggregateInput $input): JsonResponse
    {
        try {
            $form = $this->write(new CreateFormMessage($input, $request->toArray(), $request->query->getString('kind', DefaultFormKind::KEY)));
        } catch (InvalidFormDefinition $exception) {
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
    public function update(Request $request, string $id, #[MapRequestPayload] FormAggregateInput $input): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::EDIT) || throw new AccessDeniedHttpException();
        try {
            $form = $this->write(new ModifyFormMessage($id, $input, $request->toArray()));
        } catch (FormNotFound) {
            return $this->json([
                'message' => 'Not found',
            ], 404);
        } catch (FormRevisionConflict) {
            return $this->conflict($request);
        } catch (InvalidFormDefinition $exception) {
            return $this->invalid($request, $exception);
        }

        return $this->json($this->resource($form));
    }

    /**
     * A form still embedded in pages answers 409 with Sulu's referencing resources payload, which the admin turns into
     * its "delete anyway?" dialog; that dialog repeats the request with `force=true`.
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

        $this->handleSynchronously(new Envelope(new RemoveFormMessage($id), [new EnableFlushStamp()]));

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
    private function resource(FormInterface $form): FormResource
    {
        return FormResource::fromEntity($form, $this->sections->read($form), $this->sections->readOnly(), $this->sections->hidden(), $this->sections->summaries($form));
    }

    private function write(CreateFormMessage|ModifyFormMessage $message): FormInterface
    {
        try {
            $form = $this->handleSynchronously(new Envelope($message, [new EnableFlushStamp()]));
        } catch (SettingsAccessDenied $exception) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }
        if (! $form instanceof FormInterface) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the form.', $message::class));
        }

        return $form;
    }

    private function invalid(Request $request, InvalidFormDefinition $exception): JsonResponse
    {
        $message = $exception->property === null
            ? $exception->getMessage()
            : $this->translator->trans($exception->getMessage(), [], 'admin', $request->getLocale());

        // Sulu's form view shows `detail` in its toolbar error; `message` is the error of every admin endpoint. The visual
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
}
