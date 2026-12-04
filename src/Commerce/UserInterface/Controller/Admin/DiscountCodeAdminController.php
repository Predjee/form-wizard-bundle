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
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\DiscountCodeNotFound;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\InvalidDiscountCode;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\CreateDiscountCodeMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\ModifyDiscountCodeMessage;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\Message\RemoveDiscountCodeMessage;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\UserInterface\Discount\DiscountCodeUsage;
use Yiggle\FormWizardBundle\Shared\Application\Check\HandlesSynchronously;

/**
 * @internal Discount codes in the Sulu admin, guarded by the payment permission: reads need view, writes edit; a
 *           code limited to forms also needs that permission on each of them (ADR 006).
 *           Not a SecuredControllerInterface, which would map POST and DELETE to permissions the payment context does
 *           not have. Writes go as messages over `sulu_message_bus` (ADR 003).
 */
final class DiscountCodeAdminController extends AbstractController
{
    use HandlesSynchronously;

    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    public function __construct(
        private readonly DiscountCodeRepositoryInterface $codes,
        private readonly TranslatorInterface $translator,
        private readonly SecurityCheckerInterface $securityChecker,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        private readonly DiscountCodeUsage $usage,
        private readonly DiscountCodeSeriesRepositoryInterface $seriesRepository,
        private readonly DiscountFormAccess $formAccess,
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/fw/discount-codes', name: 'fw_discount_codes_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->require(PermissionTypes::VIEW);
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));
        $series = trim($request->query->getString('series'));
        if ($series !== '') {
            $this->formAccess->require($this->seriesRepository->findByUuid($series)?->getForms() ?? [], PermissionTypes::VIEW);
        }
        $result = $this->codes->findPage($page, $limit, $search !== '' ? $search : null, $series !== '' ? $series : null, $this->formAccess->deniedForms(PermissionTypes::VIEW));
        $locale = $request->getLocale();
        $row = $series !== '' ? $this->seriesRow(...) : fn (DiscountCode $code): array => $this->row($code, $locale);

        return new JsonResponse([
            '_embedded' => [
                CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES => array_map($row, $result['items']),
            ],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
            'limit' => $limit,
        ]);
    }

    #[Route('/admin/api/fw/discount-codes/{id}', name: 'fw_discount_codes_detail', methods: ['GET'])]
    public function detail(string $id): JsonResponse
    {
        $this->require(PermissionTypes::VIEW);

        return new JsonResponse($this->serialize($this->find($id, PermissionTypes::VIEW)));
    }

    #[Route('/admin/api/fw/discount-codes', name: 'fw_discount_codes_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->require(PermissionTypes::EDIT);
        $payload = $request->toArray();
        $this->formAccess->require(DiscountFormAccess::payloadForms($payload), PermissionTypes::EDIT);
        $code = $this->write(new CreateDiscountCodeMessage($payload));

        return new JsonResponse($this->serialize($code), Response::HTTP_CREATED);
    }

    #[Route('/admin/api/fw/discount-codes/{id}', name: 'fw_discount_codes_update', methods: ['PUT'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $this->require(PermissionTypes::EDIT);
        $this->find($id, PermissionTypes::EDIT);
        $payload = $request->toArray();
        $this->formAccess->require(DiscountFormAccess::payloadForms($payload), PermissionTypes::EDIT);
        $code = $this->write(new ModifyDiscountCodeMessage($id, $payload));

        return new JsonResponse($this->serialize($code));
    }

    #[Route('/admin/api/fw/discount-codes/{id}', name: 'fw_discount_codes_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $this->require(PermissionTypes::EDIT);
        $this->find($id, PermissionTypes::EDIT);

        try {
            $this->handleSynchronously(new Envelope(new RemoveDiscountCodeMessage($id), [new EnableFlushStamp()]));
        } catch (DiscountCodeNotFound) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function require(string $permission): void
    {
        $this->securityChecker->checkPermission(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
        $this->securityChecker->checkPermission(CommerceAdminKeys::SECURITY_CONTEXT, $permission);
    }

    private function find(string $id, string $permission): DiscountCode
    {
        $code = $this->codes->findByUuid($id) ?? throw new NotFoundHttpException();
        $this->formAccess->require($code->getForms(), $permission);

        return $code;
    }

    /**
     * Sulu's middleware rethrows handler exceptions unwrapped and flushes once the handler succeeded.
     */
    private function write(CreateDiscountCodeMessage|ModifyDiscountCodeMessage $message): DiscountCode
    {
        try {
            $code = $this->handleSynchronously(new Envelope($message, [new EnableFlushStamp()]));
        } catch (DiscountCodeNotFound) {
            throw new NotFoundHttpException();
        } catch (InvalidDiscountCode $exception) {
            throw new BadRequestHttpException($this->trans($exception->getMessage()));
        }
        if (! $code instanceof DiscountCode) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the code.', $message::class));
        }

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(DiscountCode $code): array
    {
        $data = [
            'id' => $code->getUuid(),
            'code' => $code->getCode(),
            'type' => $code->getType()->value,
            'value' => $code->getType() === DiscountType::Percentage ? (string) $code->getValue() : number_format($code->getValue() / 100, 2, '.', ''),
            'validFrom' => $code->getValidFrom()?->format('Y-m-d\TH:i:s'),
            'validUntil' => $code->getValidUntil()?->format('Y-m-d\TH:i:s'),
            'maxUses' => $code->getMaxUses(),
            'uses' => $code->getUses(),
            'forms' => $code->getForms(),
            'active' => $code->isActive(),
        ];

        return $this->seriesFields($code) + $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function seriesFields(DiscountCode $code): array
    {
        $series = $code->getSeries();
        if ($series === null) {
            return [];
        }
        $usedOn = $this->usage->usedOn($code);

        return [
            'active' => $code->isSwitchedOn(),
            'seriesName' => $series->getName(),
            'usedOn' => $usedOn['label'] ?? null,
            'usedOnForm' => $usedOn['form'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seriesRow(DiscountCode $code): array
    {
        return [
            'id' => $code->getUuid(),
            'code' => $code->getCode(),
            'used' => $code->getUses() > 0,
            'usedOn' => $this->usage->usedOn($code)['label'] ?? null,
            'active' => $code->isSwitchedOn(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(DiscountCode $code, string $locale): array
    {
        return [
            'id' => $code->getUuid(),
            'code' => $code->getCode(),
            'discount' => DiscountCodeUsage::discountLabel($code->getType(), $code->getValue()),
            'validUntil' => $code->getValidUntil()?->format(\DATE_ATOM),
            'uses' => $code->getMaxUses() === null
                ? (string) $code->getUses()
                : $this->translator->trans('yiggle_form_wizard.commerce.discount_codes.uses_of', [
                    '{used}' => $code->getUses(),
                    '{max}' => $code->getMaxUses(),
                ], 'admin', $locale),
            'forms' => $code->getForms() === [] ? $this->translator->trans('yiggle_form_wizard.commerce.discount_codes.all_forms', [], 'admin', $locale) : (string) \count($code->getForms()),
            'active' => $code->isActive(),
        ];
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'admin');
    }
}
