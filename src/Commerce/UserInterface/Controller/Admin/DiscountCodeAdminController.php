<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;

/**
 * @internal Discount codes in the Sulu admin; managed by everyone who may manage forms.
 */
final class DiscountCodeAdminController extends AbstractController implements SecuredControllerInterface
{
    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    public function __construct(
        private readonly DiscountCodeRepository $codes,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/api/fw/discount-codes', name: 'fw_discount_codes_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));
        $result = $this->codes->findPage($page, $limit, $search !== '' ? $search : null);
        $locale = $request->getLocale();

        return new JsonResponse([
            '_embedded' => [
                CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES => array_map(fn (DiscountCode $code): array => $this->row($code, $locale), $result['items']),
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
        return new JsonResponse($this->serialize($this->find($id)));
    }

    // Named postAction so Sulu checks the ADD permission instead of EDIT.
    #[Route('/admin/api/fw/discount-codes', name: 'fw_discount_codes_create', methods: ['POST'])]
    public function postAction(Request $request): JsonResponse
    {
        $code = new DiscountCode();
        $this->apply($code, $request->toArray());
        $this->em->persist($code);
        $this->em->flush();

        return new JsonResponse($this->serialize($code), Response::HTTP_CREATED);
    }

    #[Route('/admin/api/fw/discount-codes/{id}', name: 'fw_discount_codes_update', methods: ['PUT'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $code = $this->find($id);
        $this->apply($code, $request->toArray());
        $this->em->flush();

        return new JsonResponse($this->serialize($code));
    }

    #[Route('/admin/api/fw/discount-codes/{id}', name: 'fw_discount_codes_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $this->em->remove($this->find($id));
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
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

    private function find(string $id): DiscountCode
    {
        return $this->codes->find($id) ?? throw new NotFoundHttpException();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function apply(DiscountCode $code, array $data): void
    {
        $value = DiscountCode::normalize(\is_string($data['code'] ?? null) ? $data['code'] : '');
        if (preg_match('/^[A-Z0-9_-]{3,64}$/D', $value) !== 1) {
            throw new BadRequestHttpException($this->trans('yiggle_form_wizard.commerce.discount_codes.invalid_code'));
        }
        $existing = $this->codes->findByCode($value);
        if ($existing !== null && $existing->getUuid() !== $code->getUuid()) {
            throw new BadRequestHttpException($this->trans('yiggle_form_wizard.commerce.discount_codes.duplicate_code'));
        }

        $type = DiscountType::tryFrom(\is_string($data['type'] ?? null) ? $data['type'] : '') ?? DiscountType::Percentage;
        $amount = is_numeric($data['value'] ?? null) ? (float) $data['value'] : 0.0;
        $cents = $type === DiscountType::Percentage ? (int) round($amount) : (int) round($amount * 100);
        if ($cents <= 0 || ($type === DiscountType::Percentage && $cents > 100)) {
            throw new BadRequestHttpException($this->trans('yiggle_form_wizard.commerce.discount_codes.invalid_value'));
        }

        $forms = [];
        foreach (\is_array($data['forms'] ?? null) ? $data['forms'] : [] as $form) {
            if (\is_string($form) && $form !== '') {
                $forms[] = $form;
            }
        }

        $code->setCode($value)
            ->setType($type)
            ->setValue($cents)
            ->setValidFrom($this->date($data['validFrom'] ?? null))
            ->setValidUntil($this->date($data['validUntil'] ?? null))
            ->setMaxUses(is_numeric($data['maxUses'] ?? null) ? (int) $data['maxUses'] : null)
            ->setForms($forms)
            ->setActive(($data['active'] ?? true) !== false);
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        if (! \is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new BadRequestHttpException($this->trans('yiggle_form_wizard.commerce.discount_codes.invalid_date'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(DiscountCode $code): array
    {
        return [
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
    }

    /**
     * @return array<string, mixed>
     */
    private function row(DiscountCode $code, string $locale): array
    {
        return [
            'id' => $code->getUuid(),
            'code' => $code->getCode(),
            'discount' => $code->getType() === DiscountType::Percentage
                ? $code->getValue() . '%'
                : '€ ' . number_format($code->getValue() / 100, 2, ',', '.'),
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
