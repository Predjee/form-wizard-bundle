<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Messenger\Infrastructure\Symfony\Messenger\FlushMiddleware\EnableFlushStamp;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\Hive\Commerce\Application\Admin\DiscountCodeSeriesNotFound;
use Yiggle\Hive\Commerce\Application\Admin\InvalidDiscountCode;
use Yiggle\Hive\Commerce\Application\Admin\Message\CreateDiscountCodeSeriesMessage;
use Yiggle\Hive\Commerce\Application\Admin\Message\ModifyDiscountCodeSeriesMessage;
use Yiggle\Hive\Commerce\Application\Admin\Message\RemoveDiscountCodeSeriesMessage;
use Yiggle\Hive\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\Hive\Commerce\Domain\Model\DiscountType;
use Yiggle\Hive\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;
use Yiggle\Hive\Commerce\UserInterface\Discount\DiscountCodeUsage;
use Yiggle\Hive\Shared\Application\Check\HandlesSynchronously;
use Yiggle\Hive\Submission\Application\Export\CsvCellSanitizer;
use Yiggle\Hive\Submission\Application\Export\SpreadsheetExportWriterInterface;

/**
 * @internal Series of single-use discount codes in the Sulu admin, guarded by the payment permission like single codes:
 *           reads need view, writes edit, on every form a series is limited to as well (ADR 006). Writes go as
 *           messages over `sulu_message_bus` (ADR 003).
 */
final class DiscountCodeSeriesAdminController extends AbstractController
{
    use HandlesSynchronously;

    private const int DEFAULT_LIMIT = 20;

    private const int MAX_LIMIT = 100;

    public function __construct(
        private readonly DiscountCodeSeriesRepositoryInterface $series,
        private readonly DiscountCodeRepositoryInterface $codes,
        private readonly DiscountCodeUsage $usage,
        private readonly SpreadsheetExportWriterInterface $spreadsheets,
        private readonly TranslatorInterface $translator,
        private readonly SecurityCheckerInterface $securityChecker,
        #[Autowire(service: 'sulu_message_bus')]
        MessageBusInterface $messageBus,
        private readonly DiscountFormAccess $formAccess,
        private readonly CsvCellSanitizer $cellSanitizer = new CsvCellSanitizer(),
    ) {
        $this->messageBus = $messageBus;
    }

    #[Route('/admin/api/hive/discount-code-series', name: 'hive_discount_code_series_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $this->require(PermissionTypes::VIEW);
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(self::MAX_LIMIT, max(1, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
        $search = trim($request->query->getString('search'));
        $result = $this->series->findPage($page, $limit, $search !== '' ? $search : null, $this->formAccess->deniedForms(PermissionTypes::VIEW));
        $usage = $this->codes->usageBySeries(array_map(static fn (DiscountCodeSeries $series): string => $series->getUuid(), $result['items']));

        return new JsonResponse([
            '_embedded' => [
                CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES => array_map(fn (DiscountCodeSeries $series): array => $this->row($series, $usage[$series->getUuid()] ?? null), $result['items']),
            ],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / $limit)),
            'limit' => $limit,
        ]);
    }

    #[Route('/admin/api/hive/discount-code-series/{id}', name: 'hive_discount_code_series_detail', methods: ['GET'])]
    public function detail(string $id, Request $request): JsonResponse
    {
        $this->require(PermissionTypes::VIEW);

        return new JsonResponse($this->serialize($this->find($id, PermissionTypes::VIEW), $request->getLocale()));
    }

    #[Route('/admin/api/hive/discount-code-series', name: 'hive_discount_code_series_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->require(PermissionTypes::EDIT);
        $payload = $request->toArray();
        $this->formAccess->require(DiscountFormAccess::payloadForms($payload), PermissionTypes::EDIT);
        $series = $this->write(new CreateDiscountCodeSeriesMessage($payload));

        return new JsonResponse($this->serialize($series, $request->getLocale()), Response::HTTP_CREATED);
    }

    #[Route('/admin/api/hive/discount-code-series/{id}', name: 'hive_discount_code_series_update', methods: ['PUT'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $this->require(PermissionTypes::EDIT);
        $this->find($id, PermissionTypes::EDIT);
        $payload = $request->toArray();
        $this->formAccess->require(DiscountFormAccess::payloadForms($payload), PermissionTypes::EDIT);
        $series = $this->write(new ModifyDiscountCodeSeriesMessage($id, $payload));

        return new JsonResponse($this->serialize($series, $request->getLocale()));
    }

    #[Route('/admin/api/hive/discount-code-series/{id}', name: 'hive_discount_code_series_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $this->require(PermissionTypes::EDIT);
        $this->find($id, PermissionTypes::EDIT);

        try {
            $this->handleSynchronously(new Envelope(new RemoveDiscountCodeSeriesMessage($id), [new EnableFlushStamp()]));
        } catch (DiscountCodeSeriesNotFound) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * The codes of the series as a spreadsheet for a mail merge; CSV where the runtime cannot write one.
     */
    #[Route('/admin/api/hive/discount-code-series/{id}/download', name: 'hive_discount_code_series_download', methods: ['GET'])]
    public function download(string $id, Request $request): Response
    {
        $this->require(PermissionTypes::VIEW);
        $series = $this->find($id, PermissionTypes::VIEW);
        $locale = $request->getLocale();
        $headers = array_map(fn (string $key): string => $this->trans('yiggle_hive.commerce.discount_series.' . $key, $locale), ['export_code', 'export_used', 'export_used_on']);
        $yes = $this->trans('yiggle_hive.commerce.discount_series.export_yes', $locale);
        $no = $this->trans('yiggle_hive.commerce.discount_series.export_no', $locale);
        $rows = (function () use ($series, $yes, $no): \Generator {
            foreach ($this->codes->iterateSeries($series->getUuid()) as $code) {
                yield [$code->getCode(), $code->getUses() > 0 ? $yes : $no, $this->usage->usedOn($code)['label'] ?? null];
            }
        })();

        if (! $this->spreadsheets->isSupported()) {
            return $this->csv($series, $headers, $rows);
        }

        $response = new BinaryFileResponse($this->spreadsheets->write($series->getName(), $headers, $rows), Response::HTTP_OK, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->filename($series, 'xlsx'));
        $response->deleteFileAfterSend();

        return $response;
    }

    /**
     * @param list<string> $headers
     * @param iterable<list<string|null>> $rows
     */
    private function csv(DiscountCodeSeries $series, array $headers, iterable $rows): StreamedResponse
    {
        // The "used on" cell starts with the form title, which an editor may begin with a formula sign.
        $cells = fn (array $row): array => array_map(fn (?string $cell): string => $this->cellSanitizer->sanitize($cell ?? ''), $row);
        $response = new StreamedResponse(static function () use ($headers, $rows, $cells): void {
            $handle = fopen('php://output', 'wb');
            if (! \is_resource($handle)) {
                return;
            }
            fputcsv($handle, $cells($headers), escape: '');
            foreach ($rows as $row) {
                fputcsv($handle, $cells($row), escape: '');
            }
            fclose($handle);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->filename($series, 'csv')));

        return $response;
    }

    private function filename(DiscountCodeSeries $series, string $extension): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $series->getName()))), '-');

        return \sprintf('codes_%s_%s.%s', $slug !== '' ? $slug : $series->getUuid(), date('Ymd'), $extension);
    }

    private function require(string $permission): void
    {
        $this->securityChecker->checkPermission(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
        $this->securityChecker->checkPermission(CommerceAdminKeys::SECURITY_CONTEXT, $permission);
    }

    private function find(string $id, string $permission): DiscountCodeSeries
    {
        $series = $this->series->findByUuid($id) ?? throw new NotFoundHttpException();
        $this->formAccess->require($series->getForms(), $permission);

        return $series;
    }

    /**
     * Sulu's middleware rethrows handler exceptions unwrapped and flushes once the handler succeeded.
     */
    private function write(CreateDiscountCodeSeriesMessage|ModifyDiscountCodeSeriesMessage $message): DiscountCodeSeries
    {
        try {
            $series = $this->handleSynchronously(new Envelope($message, [new EnableFlushStamp()]));
        } catch (DiscountCodeSeriesNotFound) {
            throw new NotFoundHttpException();
        } catch (InvalidDiscountCode $exception) {
            throw new BadRequestHttpException($this->translator->trans($exception->getMessage(), $exception->parameters, 'admin'));
        }
        if (! $series instanceof DiscountCodeSeries) {
            throw new \LogicException(\sprintf('"%s" must be handled synchronously and return the series.', $message::class));
        }

        return $series;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(DiscountCodeSeries $series, string $locale): array
    {
        $usage = $this->codes->usageBySeries([$series->getUuid()])[$series->getUuid()] ?? null;

        return [
            'id' => $series->getUuid(),
            'name' => $series->getName(),
            'type' => $series->getType()->value,
            'value' => $series->getType() === DiscountType::Percentage ? (string) $series->getValue() : number_format($series->getValue() / 100, 2, '.', ''),
            'validFrom' => $series->getValidFrom()?->format('Y-m-d\TH:i:s'),
            'validUntil' => $series->getValidUntil()?->format('Y-m-d\TH:i:s'),
            'forms' => $series->getForms(),
            'active' => $series->isActive(),
            'prefix' => $series->getPrefix(),
            'codeLength' => $series->getCodeLength(),
            'usage' => $this->usageLabel($usage, $locale),
            'addCodes' => null,
        ];
    }

    /**
     * @param array{total: int, used: int}|null $usage
     * @return array<string, mixed>
     */
    private function row(DiscountCodeSeries $series, ?array $usage): array
    {
        $total = $usage['total'] ?? 0;
        $used = $usage['used'] ?? 0;

        return [
            'id' => $series->getUuid(),
            'name' => $series->getName(),
            'discount' => DiscountCodeUsage::discountLabel($series->getType(), $series->getValue()),
            'validUntil' => $series->getValidUntil()?->format(\DATE_ATOM),
            'codes' => $total,
            'used' => $used,
            'left' => $total - $used,
            'active' => $series->isActive(),
        ];
    }

    /**
     * @param array{total: int, used: int}|null $usage
     */
    private function usageLabel(?array $usage, string $locale): string
    {
        $total = $usage['total'] ?? 0;
        $used = $usage['used'] ?? 0;

        return $this->translator->trans('yiggle_hive.commerce.discount_series.usage_summary', [
            '{total}' => $total,
            '{used}' => $used,
            '{left}' => $total - $used,
        ], 'admin', $locale);
    }

    private function trans(string $key, ?string $locale = null): string
    {
        return $this->translator->trans($key, [], 'admin', $locale);
    }
}
