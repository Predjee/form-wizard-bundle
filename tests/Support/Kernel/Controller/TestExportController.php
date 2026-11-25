<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Export\CsvCellSanitizer;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;

#[Route(
    path: '/_test/fw/forms/{id}/submissions.csv',
    name: 'test_fw_export_submissions_csv',
    methods: ['GET']
)]
final readonly class TestExportController
{
    public function __construct(
        private EntityManagerInterface $em,
        private SubmissionCsvExporter $exporter,
        private CsvCellSanitizer $cellSanitizer,
    ) {
    }

    public function __invoke(string $id): Response
    {
        /** @var WizardForm|null $form */
        $form = $this->em->getRepository(WizardForm::class)->findOneBy([
            'uuid' => $id,
        ]);
        if (! $form) {
            return new Response('Form not found', Response::HTTP_NOT_FOUND);
        }

        /** @var list<WizardSubmission> $submissions */
        $submissions = $this->em->getRepository(WizardSubmission::class)->findBy(
            [
                'form' => $form,
            ],
            [
                'createdAt' => 'ASC',
            ]
        );

        $headers = $this->exporter->buildHeaders($form);

        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            throw new \RuntimeException('Unable to open temporary memory stream for CSV export.');
        }

        fwrite($fh, "\xEF\xBB\xBF");

        fputcsv($fh, array_map($this->cellSanitizer->sanitize(...), $headers), escape: '');

        foreach ($submissions as $submission) {
            foreach ($this->exporter->rowsForSubmission($form, $submission) as $row) {
                $line = [];
                foreach ($headers as $h) {
                    $line[] = $this->cellSanitizer->sanitize($row[$h] ?? '');
                }
                fputcsv($fh, $line, escape: '\\');
            }
        }

        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return new Response(
            $csv !== false ? $csv : '',
            Response::HTTP_OK,
            [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="submissions.csv"',
            ]
        );
    }
}
