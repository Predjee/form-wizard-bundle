<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class ExportControllerFunctionalTest extends FunctionalTestCase
{
    public function testExportReturnsCsvResponse(): void
    {
        $em = $this->em;

        $form = new Form();
        $form->rename('Test form');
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
        $form = new Form('formula-export-form');
        $form->rename('Formula export');

        $step = new Step('formula-step');
        $step->retitle('Formula step');
        $form->addStep($step);

        $field = new Field('formula-field');
        $field->rename('formula');
        $field->relabel('=Dangerous header');
        $field->changeType('text');
        $step->addStepField(new StepField($step, $field, 'formula-step-field'));

        $submission = new Submission($form, 'formula-submission');
        $submission->recordAnswers([
            'formula-step' => [
                'formula' => '=HYPERLINK("https://evil.tld")',
            ],
        ], SearchText::none(), AnswerKeys::none());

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
