<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Admin\OptionPlaces;

/**
 * Guarded by the form permissions, like the field usage: editors of a form see how full its options are without
 * seeing answers.
 *
 * @internal
 */
final class OptionPlacesAdminController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly FormRepositoryInterface $forms,
        private readonly OptionPlaces $places,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    #[Route('/admin/api/hive/forms/{id}/option-places', name: 'hive_admin_option_places', methods: ['GET'])]
    public function __invoke(string $id): JsonResponse
    {
        $this->formAccess->isGranted($id, FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $form = $this->forms->findWithStructure($id) ?? throw new NotFoundHttpException();

        $places = $this->places->of($form);

        return new JsonResponse([
            // Objects, so option values like "0" and "1" stay keys instead of turning the map into a list.
            'fields' => (object) array_map(static fn (array $options): object => (object) $options, $places['fields']),
            'rows' => (object) array_map(
                static fn (array $rowFields): object => (object) array_map(static fn (array $options): object => (object) $options, $rowFields),
                $places['rows'],
            ),
        ]);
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
}
