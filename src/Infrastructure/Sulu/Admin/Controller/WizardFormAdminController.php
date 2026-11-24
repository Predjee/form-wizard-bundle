<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\DTO\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Application\Exception\InvalidWizardDefinition;
use Yiggle\FormWizardBundle\Application\Service\CapacityService;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Resource\WizardFormResource;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service\WizardFormAdminSections;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service\WizardFormAggregateUpdater;

#[Route('/admin/api/fw/forms')]
final class WizardFormAdminController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly WizardFormRepository $forms,
        private readonly WizardFormAggregateUpdater $updater,
        private readonly FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private readonly DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private readonly RestHelperInterface $restHelper,
        private readonly CapacityService $capacity,
        private readonly TranslatorInterface $translator,
        private readonly WizardFormAdminSections $sections,
    ) {
    }

    #[Route('', name: 'fw_forms_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors('fw_forms_list');
        $listBuilder = $this->listBuilderFactory->create(WizardForm::class);
        /** @phpstan-ignore-next-line */
        $listBuilder->setIdField($fieldDescriptors['id']);

        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        $representation = new PaginatedRepresentation(
            array_map($this->withPlaces(...), $listBuilder->execute()),
            'fw_forms',
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $listBuilder->count(),
        );

        return $this->json($representation->toArray());
    }

    /**
     * Named for SuluSecurityListener to map POST requests to the ADD permission.
     */
    #[Route('', name: 'fw_forms_create', methods: ['POST'])]
    public function postAction(Request $request, #[MapRequestPayload] WizardFormAggregateInput $input): JsonResponse
    {
        // Persisted first: sections of other contexts store entities that take the form's identity.
        $form = new WizardForm();
        $this->em->persist($form);
        try {
            $this->updater->apply($form, $input, $request->toArray());
        } catch (InvalidWizardDefinition $exception) {
            return $this->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        $this->em->flush();

        return $this->json(WizardFormResource::fromEntity($form, $this->sections->read($form)), 201);
    }

    #[Route('/{id}', name: 'fw_forms_detail', methods: ['GET'])]
    public function getOne(string $id): JsonResponse
    {
        $form = $this->forms->findWithStructure($id);
        if (! $form) {
            return $this->json([
                'message' => 'Not found',
            ], 404);
        }

        return $this->json(WizardFormResource::fromEntity($form, $this->sections->read($form)));
    }

    #[Route('/{id}', name: 'fw_forms_update', methods: ['PUT'])]
    public function update(Request $request, string $id, #[MapRequestPayload] WizardFormAggregateInput $input): JsonResponse
    {
        $form = $this->forms->findWithStructure($id);
        if (! $form) {
            return $this->json([
                'message' => 'Not found',
            ], 404);
        }

        try {
            $this->updater->apply($form, $input, $request->toArray());
        } catch (InvalidWizardDefinition $exception) {
            return $this->json([
                'message' => $exception->getMessage(),
            ], 422);
        }
        $this->em->flush();

        return $this->json(WizardFormResource::fromEntity($form, $this->sections->read($form)));
    }

    #[Route('/{id}', name: 'fw_forms_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $form = $this->forms->find($id);
        if ($form) {
            $this->em->remove($form);
            $this->em->flush();
        }

        return $this->json(null, 204);
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return FormWizardKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    /**
     * "12 of 50 places taken" for forms with a maximum, the number of registrations otherwise.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function withPlaces(array $row): array
    {
        $form = \is_string($row['id'] ?? null) ? $this->forms->find($row['id']) : null;
        if ($form === null) {
            return $row;
        }

        $places = $this->capacity->places($form);
        $row['places'] = $places['max'] === null
            ? (string) $places['taken']
            : $this->translator->trans('yiggle_form_wizard.admin.places_taken', [
                '{taken}' => $places['taken'],
                '{max}' => $places['max'],
            ], 'admin');

        return $row;
    }
}
