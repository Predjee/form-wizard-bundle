<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authentication\UserInterface;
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
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\Hive\Ordering\Application\Admin\Message\ModifyShopSettingsMessage;
use Yiggle\Hive\Ordering\Application\Admin\OrderingActivity;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Ordering\Application\Admin\Shop\InvalidShopSettings;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsDataMapper;
use Yiggle\Hive\Ordering\Application\Admin\Shop\ShopSettingsSummaries;
use Yiggle\Hive\Ordering\Domain\Model\ShopSettings;
use Yiggle\Hive\Ordering\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsStoreInterface;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Tax\Application\Admin\Message\AddTaxRateMessage;
use Yiggle\Hive\Tax\Application\Admin\Message\RemoveTaxRateMessage;
use Yiggle\Hive\Tax\Application\Admin\SellerTaxRateSchedule;
use Yiggle\Hive\Tax\Application\Admin\TaxRateNotFound;
use Yiggle\Hive\Tax\Application\Official\ShopTaxRateFindings;
use Yiggle\Hive\Tax\Application\Regime\TaxQuoter;

/**
 * @internal The shop settings in the Sulu admin, one record with the fixed id `shop`, and the VAT rates of the
 *           seller's country, guarded by the payment permission: reading needs view, saving edit. Writes go as a
 *           message over `sulu_message_bus`.
 */
final class ShopSettingsAdminController extends AbstractController
{
    use HandlesSynchronously;

    public function __construct(
        private readonly ShopSettingsRepositoryInterface $settings,
        private readonly FormPaymentSettingsStoreInterface $paymentSettings,
        private readonly ShopSettingsDataMapper $mapper,
        private readonly ShopSettingsSummaries $summaries,
        private readonly SellerTaxRateSchedule $taxRates,
        private readonly ShopTaxRateFindings $findings,
        private readonly TaxQuoter $taxes,
        private readonly SecurityCheckerInterface $securityChecker,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        #[Autowire(param: 'yiggle_hive.commerce.invoices.enabled')]
        private readonly bool $invoices,
        private readonly ?TokenStorageInterface $tokenStorage = null,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/shop-settings/{id}', name: 'hive_shop_settings_detail', methods: ['GET'])]
    public function detail(string $id, Request $request): JsonResponse
    {
        $this->require($id, PermissionTypes::VIEW);

        return new JsonResponse($this->serialize($this->settings->find() ?? new ShopSettings(), $request->getLocale()));
    }

    #[Route('/admin/api/hive/shop-settings/{id}', name: 'hive_shop_settings_update', methods: ['PUT'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $this->require($id, PermissionTypes::EDIT);

        try {
            $settings = $this->handleSynchronously(new Envelope(new ModifyShopSettingsMessage($request->toArray()), [new EnableFlushStamp()]));
        } catch (InvalidShopSettings $exception) {
            return $this->invalid($exception, $request);
        }
        if (! $settings instanceof ShopSettings) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the settings.', ModifyShopSettingsMessage::class));
        }

        return new JsonResponse($this->serialize($settings, $request->getLocale()));
    }

    #[Route('/admin/api/hive/shop-settings/{id}/tax-rates', name: 'hive_shop_settings_tax_rates', methods: ['GET'])]
    public function taxRates(string $id): JsonResponse
    {
        $this->require($id, PermissionTypes::VIEW);

        return new JsonResponse($this->serializeTaxRates());
    }

    #[Route('/admin/api/hive/shop-settings/{id}/tax-rates', name: 'hive_shop_settings_tax_rates_add', methods: ['POST'])]
    public function addTaxRate(string $id, Request $request): JsonResponse
    {
        $this->require($id, PermissionTypes::EDIT);

        $user = $this->tokenStorage?->getToken()?->getUser();
        try {
            $this->handleSynchronously(new Envelope(
                new AddTaxRateMessage($request->toArray(), $user instanceof UserInterface ? $user->getId() : null),
                [new EnableFlushStamp()],
            ));
        } catch (InvalidShopSettings $exception) {
            return $this->invalid($exception, $request);
        }

        return new JsonResponse($this->serializeTaxRates(), Response::HTTP_CREATED);
    }

    #[Route('/admin/api/hive/shop-settings/{id}/tax-rates/{rateId}', name: 'hive_shop_settings_tax_rates_remove', methods: ['DELETE'], requirements: [
        'rateId' => '\d+',
    ])]
    public function removeTaxRate(string $id, int $rateId, Request $request): JsonResponse
    {
        $this->require($id, PermissionTypes::EDIT);

        try {
            $this->handleSynchronously(new Envelope(new RemoveTaxRateMessage($rateId), [new EnableFlushStamp()]));
        } catch (TaxRateNotFound) {
            throw new NotFoundHttpException();
        } catch (InvalidShopSettings $exception) {
            return $this->invalid($exception, $request);
        }

        return new JsonResponse($this->serializeTaxRates());
    }

    private function require(string $id, string $permission): void
    {
        $this->securityChecker->checkPermission(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::VIEW);
        $this->securityChecker->checkPermission(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, $permission);
        if ($id !== OrderingActivity::SHOP_SETTINGS_ID) {
            throw new NotFoundHttpException();
        }
    }

    private function invalid(InvalidShopSettings $exception, Request $request): JsonResponse
    {
        $message = $this->translator->trans($exception->getMessage(), [], 'admin', $request->getLocale());

        return new JsonResponse([
            'message' => $message,
            'detail' => $message,
            'property' => $exception->property,
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTaxRates(): array
    {
        $settings = $this->settings->find() ?? new ShopSettings();

        return [
            'country' => $settings->getCountry(),
            'chargesTax' => $settings->chargesTax(),
            'canEdit' => $this->securityChecker->hasPermission(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::EDIT),
            'categories' => $this->taxRates->of($settings->getCountry()),
            'types' => $this->taxRates->types($settings->getCountry()),
            'findings' => $this->findings->rows(),
        ];
    }

    /**
     * The settings with the section summaries; who may only view them gets every section read-only.
     *
     * @return array<string, mixed>
     */
    private function serialize(ShopSettings $settings, string $locale): array
    {
        $canEdit = $this->securityChecker->hasPermission(OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT, PermissionTypes::EDIT);

        return [
            'id' => OrderingActivity::SHOP_SETTINGS_ID,
            ...$this->mapper->read($settings),
            'invoicesEnabled' => $this->invoices,
            'invoicesInUse' => $this->invoices && $this->paymentSettings->anySendsInvoices(),
            'taxRegime' => $this->taxes->regimeAlias(),
            ShopSettingsDataMapper::FORMS_SELL_ABROAD => $this->paymentSettings->anyHasOwnCustomersAbroad(),
            ShopSettingsDataMapper::FORMS_SELL_TO_BUSINESSES => $this->paymentSettings->anyHasOwnBusinessBuyers(),
            ShopSettingsDataMapper::REGION_COUNTRIES => $this->taxes->countriesTaxedPerRegion(),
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
