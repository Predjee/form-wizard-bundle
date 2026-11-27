<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * Answer filters reach the admin export: non-matching submissions and repeatable group rows are left out.
 */
final class ExportAnswerFilterFunctionalTest extends FunctionalTestCase
{
    private const string FORM = 'export-filter-form';

    private const string STEP = 'export-filter-step';

    public function testCsvExportAppliesAnswerFilters(): void
    {
        $this->formWithSubmissions();

        $this->client->request('GET', $this->url('csv'));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/csv', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $this->assertOnlyMatchingAnswers($this->client->getInternalResponse()->getContent());
    }

    #[RequiresPhpExtension('zip')]
    public function testExcelExportAppliesAnswerFilters(): void
    {
        $this->formWithSubmissions();

        $this->client->request('GET', $this->url('xlsx'));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('spreadsheetml', (string) $this->client->getResponse()->headers->get('Content-Type'));

        $path = (string) tempnam(sys_get_temp_dir(), 'fw-export-test');
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        $this->assertOnlyMatchingAnswers($sheet);
    }

    public function testUnknownFilterFieldIsRejected(): void
    {
        $this->formWithSubmissions();

        $this->client->request('GET', '/admin/api/fw/forms/' . self::FORM . '/submissions.csv?' . http_build_query([
            'filters' => json_encode([[
                'key' => self::STEP . '::unknown',
                'operator' => 'is',
                'value' => 'x',
            ]], \JSON_THROW_ON_ERROR),
        ]));

        self::assertResponseStatusCodeSame(422);
    }

    private function assertOnlyMatchingAnswers(string $content): void
    {
        self::assertStringContainsString('anna@school.tld', $content);
        self::assertStringContainsString('Anna', $content);
        self::assertStringNotContainsString('Bram', $content, 'A row of another school is left out.');
        self::assertStringNotContainsString('cees@other.tld', $content, 'A submission with a non-matching answer is left out.');
        self::assertStringNotContainsString('Cees', $content);
    }

    private function url(string $format): string
    {
        return '/admin/api/fw/forms/' . self::FORM . '/submissions.' . $format . '?' . http_build_query([
            'filters' => json_encode([
                [
                    'key' => self::STEP . '::email',
                    'operator' => 'contains',
                    'value' => 'school.tld',
                ],
                [
                    'key' => self::STEP . '::participants::school',
                    'operator' => 'is',
                    'value' => 'a',
                ],
            ], \JSON_THROW_ON_ERROR),
        ]);
    }

    private function formWithSubmissions(): void
    {
        $this->client->disableReboot();

        $form = new WizardForm(self::FORM);
        $form->setTitle('Export filter');
        $step = new WizardStep(self::STEP);
        $step->setTitle('Step');
        $form->addStep($step);

        $email = new WizardField('export-filter-email');
        $email->setName('email');
        $email->setLabel('Email');
        $email->setType('email');
        $step->addStepField(new WizardStepField($step, $email, 'export-filter-email-sf'));

        $participants = new WizardField('export-filter-participants');
        $participants->setName('participants');
        $participants->setLabel('Participants');
        $participants->setType('wizard_repeatable_group');
        $participants->setConfig([
            'rowFields' => [
                [
                    'type' => 'text',
                    'name' => 'name',
                    'label' => 'Name',
                ],
                [
                    'type' => 'choice_with_price',
                    'name' => 'school',
                    'label' => 'School',
                    'options' => [[
                        'label' => 'School A',
                        'value' => 'a',
                    ], [
                        'label' => 'School B',
                        'value' => 'b',
                    ]],
                ],
            ],
        ]);
        $step->addStepField(new WizardStepField($step, $participants, 'export-filter-participants-sf'));

        $this->em->persist($email);
        $this->em->persist($participants);
        $this->em->persist($form);
        $this->em->persist($this->submission($form, 'export-filter-1', 'anna@school.tld', [['Anna', 'a'], ['Bram', 'b']]));
        $this->em->persist($this->submission($form, 'export-filter-2', 'cees@other.tld', [['Cees', 'a']]));
        $this->em->flush();
    }

    /**
     * @param list<array{string, string}> $rows
     */
    private function submission(WizardForm $form, string $uuid, string $email, array $rows): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setData([
            self::STEP => [
                'email' => $email,
                'participants' => array_map(static fn (array $row): array => [
                    'name' => $row[0],
                    'school' => $row[1],
                ], $rows),
            ],
        ]);

        return $submission;
    }
}
