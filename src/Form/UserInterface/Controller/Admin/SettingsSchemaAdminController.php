<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\UserInterface\Controller\Admin;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsAccessInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSchema;

/**
 * The sections and fields of a settings screen for the admin's settings document (ADR 024). Like Sulu's form
 * metadata it holds definitions, no data; the values and what may be changed come with the resource.
 *
 * @internal
 */
#[AsController]
final readonly class SettingsSchemaAdminController
{
    public function __construct(
        private SettingsSchema $schema,
        private FormSettingsAccessInterface $access,
    ) {
    }

    #[Route('/admin/api/hive/settings-schema/{screen}', name: 'hive_settings_schema', methods: ['GET'], requirements: [
        'screen' => '[a-z0-9_]+',
    ])]
    public function __invoke(string $screen, Request $request): JsonResponse
    {
        if (FormSettingsTab::fromFormKey($screen) !== null && ! $this->access->canView(FormAdminPermissions::SECURITY_CONTEXT)) {
            throw new AccessDeniedHttpException();
        }

        $schema = $this->schema->of($screen, $request->getLocale()) ?? throw new NotFoundHttpException();
        $response = new JsonResponse($schema);
        $response->setPrivate();

        return $response;
    }
}
