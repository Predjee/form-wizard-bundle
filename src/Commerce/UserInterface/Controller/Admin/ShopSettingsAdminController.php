<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceActivity;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\ModifyShopSettingsMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\InvalidShopSettings;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsDataMapper;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\ShopSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Shared\Application\Check\HandlesSynchronously;

/**
 * @internal The shop settings in the Sulu admin, one record with the fixed id `shop`, guarded by the payment
 *           permission: reading needs view, saving edit. Writes go as a message over `sulu_message_bus` (ADR 003).
 */
final class ShopSettingsAdminController extends AbstractController
{
    use HandlesSynchronously;

    public function __construct(
        private readonly ShopSettingsRepositoryInterface $settings,
        private readonly ShopSettingsDataMapper $mapper,
        private readonly ShopSettingsSummaries $summaries,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/fw/shop-settings/{id}', name: 'fw_shop_settings_detail', methods: ['GET'])]
    public function detail(string $id, Request $request): JsonResponse
    {
        $this->require($id, PermissionTypes::VIEW);

        return new JsonResponse($this->serialize($this->settings->find() ?? new ShopSettings(), $request->getLocale()));
    }

    #[Route('/admin/api/fw/shop-settings/{id}', name: 'fw_shop_settings_update', methods: ['PUT'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $this->require($id, PermissionTypes::EDIT);

        try {
            $settings = $this->handleSynchronously(new Envelope(new ModifyShopSettingsMessage($request->toArray()), [new EnableFlushStamp()]));
        } catch (InvalidShopSettings $exception) {
            $message = $this->translator->trans($exception->getMessage(), [], 'admin', $request->getLocale());

            return new JsonResponse([
                'message' => $message,
                'detail' => $message,
                'property' => $exception->property,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (! $settings instanceof ShopSettings) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the settings.', ModifyShopSettingsMessage::class));
        }

        return new JsonResponse($this->serialize($settings, $request->getLocale()));
    }

    private function require(string $id, string $permission): void
    {
        $this->securityChecker->checkPermission(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
        $this->securityChecker->checkPermission(CommerceAdminKeys::SECURITY_CONTEXT, $permission);
        if ($id !== CommerceActivity::SHOP_SETTINGS_ID) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * The settings with the section summaries; who may only view them gets every section read-only.
     *
     * @return array<string, mixed>
     */
    private function serialize(ShopSettings $settings, string $locale): array
    {
        $canEdit = $this->securityChecker->hasPermission(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);

        return [
            'id' => CommerceActivity::SHOP_SETTINGS_ID,
            ...$this->mapper->read($settings),
            FormSettingsSections::SUMMARIES_KEY => array_map(
                static fn (SettingsSummary $summary): array => [
                    'key' => $summary->key,
                    'parameters' => (object) $summary->parameters,
                ],
                $this->summaries->of($settings, $locale),
            ),
            FormSettingsSections::READ_ONLY_KEY => $canEdit ? [] : ShopSettingsSummaries::SECTIONS,
        ];
    }
}
