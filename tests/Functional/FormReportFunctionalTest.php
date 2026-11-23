<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use Yiggle\FormWizardBundle\Domain\Entity\SentNotification;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

final class FormReportFunctionalTest extends FunctionalTestCase
{
    public function testListShowsFinishedRegistrationsPerForm(): void
    {
        $this->createForm();

        $this->client->request('GET', '/admin/api/fw/reports');

        self::assertResponseIsSuccessful();
        self::assertSame(
            [[
                'id' => 'report-form',
                'title' => 'Walk',
                'registrations' => 2,
            ]],
            $this->json()['_embedded']['fw_form_reports'],
        );
    }

    public function testDetailReturnsOnlyIdAndTitle(): void
    {
        $this->createForm();

        $this->client->request('GET', '/admin/api/fw/reports/report-form');

        self::assertResponseIsSuccessful();
        self::assertSame([
            'id' => 'report-form',
            'title' => 'Walk',
        ], $this->json());
    }

    public function testRowsCountStatusesAnswersOfFinishedRegistrationsAndMails(): void
    {
        $this->createForm();

        $this->client->request('GET', '/admin/api/fw/reports/report-form/rows');

        self::assertResponseIsSuccessful();
        $rows = [];
        foreach ($this->json()['_embedded']['fw_form_report_rows'] as $row) {
            $rows[$row['id']] = [$row['count'], $row['amount']];
        }

        self::assertSame([1, '€ 10,00'], $rows['status.open.EUR']);
        self::assertSame([2, '€ 30,00'], $rows['status.completed.EUR']);
        self::assertSame([3, ''], $rows['status.total']);
        self::assertSame([3, ''], $rows['rows.step::participants']);
        self::assertSame([2, ''], $rows['answer.step::participants::distance.5']);
        self::assertSame([1, ''], $rows['answer.step::participants::distance.10']);
        self::assertSame([1, ''], $rows['mail.confirmation']);
        self::assertSame([1, ''], $rows['mail.unsent']);
        self::assertArrayNotHasKey('mail.payment_reminder', $rows);
    }

    public function testUnknownFormIsNotFound(): void
    {
        $this->expectOutputRegex('/NotFoundHttpException/');
        $this->client->request('GET', '/admin/api/fw/reports/missing/rows');

        self::assertResponseStatusCodeSame(404);
    }

    private function createForm(): void
    {
        $form = new WizardForm('report-form');
        $form->setTitle('Walk');

        $step = new WizardStep('step');
        $step->setTitle('Participants');
        $form->addStep($step);

        $field = new WizardField('field-participants');
        $field->setName('participants');
        $field->setLabel('Participants');
        $field->setType('wizard_repeatable_group');
        $field->setConfig([
            'rowFields' => [
                [
                    'type' => 'text',
                    'name' => 'name',
                    'label' => 'Name',
                ],
                [
                    'type' => 'choice_with_price',
                    'name' => 'distance',
                    'label' => 'Distance',
                    'options' => [
                        [
                            'label' => '5 km',
                            'value' => '5',
                        ],
                        [
                            'label' => '10 km',
                            'value' => '10',
                        ],
                    ],
                ],
            ],
        ]);
        $step->addStepField(new WizardStepField($step, $field, 'step-field-participants'));

        $this->em->persist($field);
        $this->em->persist($form);

        $paid = $this->submission($form, 'paid', PaymentStatus::Completed, 2000, [[
            'name' => 'A',
            'distance' => '5',
        ], [
            'name' => 'B',
            'distance' => '10',
        ]]);
        $this->submission($form, 'paid-later', PaymentStatus::Completed, 1000, [[
            'name' => 'C',
            'distance' => '5',
        ]]);
        $this->submission($form, 'open', PaymentStatus::Open, 1000, [[
            'name' => 'D',
            'distance' => '10',
        ]]);
        $this->em->persist(new SentNotification($paid, 'confirmation'));

        $this->em->flush();
    }

    /**
     * @param list<array<string, string>> $participants
     */
    private function submission(WizardForm $form, string $uuid, PaymentStatus $status, int $cents, array $participants): WizardSubmission
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setStatus($status);
        $submission->setTotalAmountCents($cents);
        $submission->setData([
            'step' => [
                'participants' => $participants,
            ],
        ]);
        $this->em->persist($submission);

        return $submission;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($data);

        return $data;
    }
}
