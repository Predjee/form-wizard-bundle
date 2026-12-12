<?php

declare(strict_types=1);

namespace Yiggle\Hive\Discount\UserInterface\Controller\Admin;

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
use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;
use Yiggle\Hive\Discount\Application\Admin\DiscountCodeNotFound;
use Yiggle\Hive\Discount\Application\Admin\DiscountCodeSeriesNotFound;
use Yiggle\Hive\Discount\Application\Admin\DiscountListQueryInterface;
use Yiggle\Hive\Discount\Application\Admin\Message\RemoveDiscountCodeMessage;
use Yiggle\Hive\Discount\Application\Admin\Message\RemoveDiscountCodeSeriesMessage;
use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;
use Yiggle\Hive\Discount\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\Hive\Discount\UserInterface\DiscountCodeUsage;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;

/**
 * @internal The one admin list of single discount codes and code series. Each kind keeps its own endpoints
 *           for its details; this one lists both, tells the admin which kind an id is, and removes either. Guarded
 *           like the others: payment view or edit, and the same permission on every form a discount is limited to.
 */
final class DiscountAdminController extends AbstractController
{
    use HandlesSynchronously;

    public const string KIND_CODE = 'code';

    public const string KIND_SERIES = 'series';

    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    public function __construct(
        private readonly DiscountListQueryInterface $discounts,
        private readonly DiscountCodeRepositoryInterface $codes,
        private readonly TranslatorInterface $translator,
        private readonly SecurityCheckerInterface $securityChecker,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        private readonly DiscountFormAccess $formAccess,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/discounts', name: 'hive_discounts_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->require(PermissionTypes::VIEW);
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));
        $result = $this->discounts->findPage($page, $limit, $search !== '' ? $search : null, $this->formAccess->deniedForms(PermissionTypes::VIEW));
        $seriesUuids = array_values(array_map(
            static fn (DiscountCodeSeries $series): string => $series->getUuid(),
            array_filter($result['items'], static fn (DiscountCode|DiscountCodeSeries $item): bool => $item instanceof DiscountCodeSeries),
        ));
        $usage = $seriesUuids === [] ? [] : $this->codes->usageBySeries($seriesUuids);
        $locale = $request->getLocale();

        return new JsonResponse([
            '_embedded' => [
                DiscountAdminKeys::RESOURCE_KEY_DISCOUNTS => array_map(
                    fn (DiscountCode|DiscountCodeSeries $item): array => $item instanceof DiscountCode
                        ? $this->codeRow($item, $locale)
                        : $this->seriesRow($item, $usage[$item->getUuid()] ?? null, $locale),
                    $result['items'],
                ),
            ],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
            'limit' => $limit,
        ]);
    }

    /**
     * Tells the admin which view opens a row.
     */
    #[Route('/admin/api/hive/discounts/{id}', name: 'hive_discounts_detail', methods: ['GET'])]
    public function detail(string $id): JsonResponse
    {
        $this->require(PermissionTypes::VIEW);
        $discount = $this->find($id, PermissionTypes::VIEW);

        return new JsonResponse([
            'id' => $discount->getUuid(),
            'kind' => $discount instanceof DiscountCode ? self::KIND_CODE : self::KIND_SERIES,
        ]);
    }

    #[Route('/admin/api/hive/discounts/{id}', name: 'hive_discounts_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $this->require(PermissionTypes::EDIT);
        $discount = $this->find($id, PermissionTypes::EDIT);
        $message = $discount instanceof DiscountCode
            ? new RemoveDiscountCodeMessage($id)
            : new RemoveDiscountCodeSeriesMessage($id);

        try {
            $this->handleSynchronously(new Envelope($message, [new EnableFlushStamp()]));
        } catch (DiscountCodeNotFound|DiscountCodeSeriesNotFound) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function require(string $permission): void
    {
        $this->securityChecker->checkPermission(PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
        $this->securityChecker->checkPermission(PaymentAdminKeys::SECURITY_CONTEXT, $permission);
    }

    private function find(string $id, string $permission): DiscountCode|DiscountCodeSeries
    {
        $discount = $this->discounts->find($id) ?? throw new NotFoundHttpException();
        $this->formAccess->require($discount->getForms(), $permission);

        return $discount;
    }

    /**
     * @return array<string, mixed>
     */
    private function codeRow(DiscountCode $code, string $locale): array
    {
        return [
            'id' => $code->getUuid(),
            'kind' => self::KIND_CODE,
            'name' => $code->getCode(),
            'kindLabel' => $this->trans('yiggle_hive.commerce.discount_codes.kind_code', $locale),
            'discount' => DiscountCodeUsage::discountLabel($code->getType(), $code->getValue()),
            'validUntil' => $code->getValidUntil()?->format(\DATE_ATOM),
            'uses' => $code->getMaxUses() === null
                ? (string) $code->getUses()
                : $this->translator->trans('yiggle_hive.commerce.discount_codes.uses_of', [
                    '{used}' => $code->getUses(),
                    '{max}' => $code->getMaxUses(),
                ], 'admin', $locale),
            'forms' => $this->forms($code->getForms(), $locale),
            'active' => $code->isActive(),
        ];
    }

    /**
     * @param array{total: int, used: int}|null $usage
     *
     * @return array<string, mixed>
     */
    private function seriesRow(DiscountCodeSeries $series, ?array $usage, string $locale): array
    {
        $total = $usage['total'] ?? 0;
        $used = $usage['used'] ?? 0;

        return [
            'id' => $series->getUuid(),
            'kind' => self::KIND_SERIES,
            'name' => $series->getName(),
            'kindLabel' => $this->trans('yiggle_hive.commerce.discount_codes.kind_series', $locale),
            'discount' => DiscountCodeUsage::discountLabel($series->getType(), $series->getValue()),
            'validUntil' => $series->getValidUntil()?->format(\DATE_ATOM),
            'uses' => $this->translator->trans('yiggle_hive.commerce.discount_series.usage_summary', [
                '{total}' => $total,
                '{used}' => $used,
                '{left}' => $total - $used,
            ], 'admin', $locale),
            'forms' => $this->forms($series->getForms(), $locale),
            'active' => $series->isActive(),
        ];
    }

    /**
     * @param list<string> $forms
     */
    private function forms(array $forms, string $locale): string
    {
        return $forms === [] ? $this->trans('yiggle_hive.commerce.discount_codes.all_forms', $locale) : (string) \count($forms);
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans($key, [], 'admin', $locale);
    }
}
