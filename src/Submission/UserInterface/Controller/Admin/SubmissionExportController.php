<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Application\Export\ExportFilterFactory;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportFilter;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportSourceInterface;
use Yiggle\Hive\Submission\UserInterface\Http\ExportDownload;

/**
 * Exports the submissions of one form as Excel (.xlsx, needs ext-zip) or CSV, filtered by period,
 * payment status, total and answers. Without filters a form with payments exports paid submissions only.
 *
 * @internal
 */
final class SubmissionExportController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly FormRepositoryInterface $forms,
        private readonly SubmissionExportSourceInterface $submissions,
        private readonly SubmissionCsvExporter $exporter,
        private readonly ExportFilterFactory $filters,
        private readonly ExportDownload $download,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    #[Route('/admin/api/hive/forms/{id}/submissions.{format}', name: 'hive_admin_export_submissions_csv', requirements: [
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

        $questions = $this->exporter->questions($form, $this->submissions->definitionsForExport($form->getUuid(), $filter));
        $headers = $this->exporter->buildHeaders($form, $questions);
        $rows = (function () use ($form, $filter, $headers, $questions): \Generator {
            foreach ($this->submissions->batchesForExport($form->getUuid(), $filter) as $batch) {
                foreach ($this->exporter->exportBatch($form, $batch, $filter, $questions) as $row) {
                    yield array_map(static fn (string $header): mixed => $row[$header] ?? '', $headers);
                }
            }
        })();

        return $this->download->send('export', $form->getTitle(), $form->getUuid(), $headers, $rows, $format === 'xlsx');
    }

    #[Route('/admin/api/hive/forms/{id}/export-options', name: 'hive_admin_export_options', methods: ['GET'])]
    public function options(string $id, Request $request): JsonResponse
    {
        return new JsonResponse($this->filters->options($this->form($id), $request->getLocale()));
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function form(string $id): FormInterface
    {
        $this->formAccess->isGranted($id, SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();

        return $this->forms->findByUuid($id) ?? throw new NotFoundHttpException();
    }

    private function defaultFilter(FormInterface $form): SubmissionExportFilter
    {
        $options = $this->filters->options($form, 'en');

        return $this->filters->fromQuery($form, [
            'statuses' => $options['defaultStatuses'],
        ]);
    }
}
