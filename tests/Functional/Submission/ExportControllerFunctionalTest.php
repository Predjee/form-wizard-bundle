<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class ExportControllerFunctionalTest extends FunctionalTestCase
{
    public function testExportReturnsCsvResponse(): void
    {
        $em = $this->em;

        $form = new WizardForm();
        $form->setTitle('Test form');
        $em->persist($form);
        $em->flush();

        $uuid = $form->getUuid();

        $this->client->request('GET', '/admin/api/hive/forms/' . $uuid . '/submissions.csv');

        $response = $this->client->getResponse();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $content = $this->client->getInternalResponse()->getContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content, 'The CSV must start with a UTF-8 BOM.');

        $this->assertStringContainsString('"Submission Date"', $content);
    }

    public function testExportSanitizesFormulaPrefixesInHeadersAndValues(): void
    {
        $form = new WizardForm('formula-export-form');
        $form->setTitle('Formula export');

        $step = new WizardStep('formula-step');
        $step->setTitle('Formula step');
        $form->addStep($step);

        $field = new WizardField('formula-field');
        $field->setName('formula');
        $field->setLabel('=Dangerous header');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, 'formula-step-field'));

        $submission = new WizardSubmission('formula-submission');
        $submission->setForm($form);
        $submission->setData([
            'formula-step' => [
                'formula' => '=HYPERLINK("https://evil.tld")',
            ],
        ]);

        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->flush();

        $this->client->request('GET', '/admin/api/hive/forms/formula-export-form/submissions.csv');

        self::assertResponseIsSuccessful();
        $content = $this->client->getInternalResponse()->getContent();
        $lines = explode("\n", ltrim($content, "\xEF\xBB\xBF"));
        $headers = str_getcsv($lines[0], ';', escape: '');
        $values = str_getcsv($lines[1], ';', escape: '');

        $column = array_search("'=Dangerous header", $headers, true);
        self::assertIsInt($column, 'The formula in the header is defused.');
        self::assertSame("'=HYPERLINK(\"https://evil.tld\")", $values[$column]);
    }
}
