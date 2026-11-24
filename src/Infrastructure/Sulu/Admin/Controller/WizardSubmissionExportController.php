<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller;

use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Application\Export\CsvCellSanitizer;
use Yiggle\FormWizardBundle\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Application\Export\SubmissionExportFilter;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Infrastructure\Export\XlsxWriter;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Export\ExportFilterFactory;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;

/**
 * Exports the submissions of one form as Excel (.xlsx, needs ext-zip) or CSV, filtered by period,
 * payment status, total and answers. Without filters a form with payments exports paid submissions only.
 */
final class WizardSubmissionExportController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepository $forms,
        private readonly WizardSubmissionRepository $submissions,
        private readonly SubmissionCsvExporter $exporter,
        private readonly CsvCellSanitizer $cellSanitizer,
        private readonly ExportFilterFactory $filters,
    ) {
    }

    #[Route('/admin/api/fw/forms/{id}/submissions.{format}', name: 'fw_admin_export_submissions_csv', requirements: [
        'format' => 'csv|xlsx',
    ], methods: ['GET'])]
    public function __invoke(string $id, string $format, Request $request): Response
    {
        $form = $this->form($id);

        try {
            $filter = $request->query->has('statuses') || $request->query->has('filters') || $request->query->has('from') || $request->query->has('to')
                || $request->query->has('minTotal') || $request->query->has('maxTotal')
                ? $this->filters->fromQuery($form, $request->query->all())
                : $this->defaultFilter($form);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse([
                'message' => $exception->getMessage(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($format === 'xlsx' && XlsxWriter::isSupported()) {
            return $this->xlsx($form, $filter);
        }

        return $this->csv($form, $filter);
    }

    #[Route('/admin/api/fw/forms/{id}/export-options', name: 'fw_admin_export_options', methods: ['GET'])]
    public function options(string $id, Request $request): JsonResponse
    {
        return new JsonResponse($this->filters->options($this->form($id), $request->getLocale()));
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function form(string $id): WizardFormInterface
    {
        return $this->forms->find($id) ?? throw new NotFoundHttpException();
    }

    private function defaultFilter(WizardFormInterface $form): SubmissionExportFilter
    {
        $options = $this->filters->options($form, 'en');

        return $this->filters->fromQuery($form, [
            'statuses' => $options['defaultStatuses'],
        ]);
    }

    private function xlsx(WizardFormInterface $form, SubmissionExportFilter $filter): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $headers = $this->exporter->buildHeaders($form);
        $writer = new XlsxWriter($form->getTitle());
        $writer->addHeader($headers);

        foreach ($this->submissions->iterateForExport($form->getUuid(), $filter) as $submission) {
            foreach ($this->exporter->exportRows($form, $submission, $filter) as $row) {
                $writer->addRow(array_map(static fn (string $header): mixed => $row[$header] ?? '', $headers));
            }
        }

        $response = new BinaryFileResponse($writer->finish(), Response::HTTP_OK, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->filename($form, 'xlsx'));
        $response->deleteFileAfterSend();

        return $response;
    }

    private function csv(WizardFormInterface $form, SubmissionExportFilter $filter): StreamedResponse
    {
        $headers = $this->exporter->buildHeaders($form);
        $submissions = $this->submissions->iterateForExport($form->getUuid(), $filter);

        $response = new StreamedResponse(function () use ($headers, $submissions, $form, $filter): void {
            $handle = fopen('php://output', 'wb');
            if (! \is_resource($handle)) {
                throw new \RuntimeException('Unable to open output stream for CSV export.');
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map($this->cellSanitizer->sanitize(...), $headers), ';', escape: '\\');

            foreach ($submissions as $submission) {
                foreach ($this->exporter->exportRows($form, $submission, $filter) as $row) {
                    $line = [];
                    foreach ($headers as $header) {
                        $line[] = $this->cellSanitizer->sanitize(SubmissionCsvExporter::formatCell($row[$header] ?? ''));
                    }
                    fputcsv($handle, $line, ';', escape: '\\');
                }
            }
            fclose($handle);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->filename($form, 'csv')));

        return $response;
    }

    private function filename(WizardFormInterface $form, string $extension): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $form->getTitle()))), '-');

        return \sprintf('export_%s_%s.%s', $slug !== '' ? $slug : $form->getUuid(), date('Ymd'), $extension);
    }
}
