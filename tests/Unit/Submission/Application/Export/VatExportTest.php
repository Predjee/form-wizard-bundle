<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\VatFormFixture;

final class VatExportTest extends TestCase
{
    use VatFormFixture;

    private const string TOTAL = 'yiggle_form_wizard.submission.csv.total_paid';

    private const string EXCL_VAT = 'yiggle_form_wizard.submission.csv.total_excl_vat';

    private const string VAT = 'yiggle_form_wizard.submission.csv.vat';

    private InMemoryFormPaymentSettings $paymentSettings;

    #[\Override]
    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
    }

    public function testPaidFormExportsAmountsExcludingVatVatAndIncludingVat(): void
    {
        $form = $this->paidForm();
        $exporter = $this->exporter();

        $headers = $exporter->buildHeaders($form);
        self::assertContains(self::TOTAL, $headers);
        self::assertContains(self::EXCL_VAT, $headers);
        self::assertContains(self::VAT, $headers);

        $rows = $exporter->rowsForSubmission($form, $this->submission($form, SubmissionStatus::Completed));
        self::assertCount(1, $rows);
        self::assertSame('20,55', $rows[0][self::TOTAL]);
        self::assertSame('18,00', $rows[0][self::EXCL_VAT]);
        self::assertSame('2,55', $rows[0][self::VAT]);
    }

    public function testUnpaidSubmissionIsNotExported(): void
    {
        $form = $this->paidForm();

        self::assertSame([], $this->exporter()->rowsForSubmission($form, $this->submission($form, SubmissionStatus::AwaitingPayment)));
    }

    public function testFormWithoutPaymentHasNoAmountColumns(): void
    {
        $headers = $this->exporter()->buildHeaders($this->form());

        self::assertNotContains(self::EXCL_VAT, $headers);
        self::assertNotContains(self::VAT, $headers);
    }

    private function paidForm(): WizardForm
    {
        $form = $this->form();
        $this->paymentSettings->save($form, new PaymentSettings(PaymentMode::Required));

        return $form;
    }

    private function submission(WizardForm $form, SubmissionStatus $status): WizardSubmission
    {
        $submission = new WizardSubmission('submission');
        $submission->setForm($form);
        $submission->setData($this->data());
        $submission->setStatus($status);

        return $submission;
    }

    private function exporter(): SubmissionCsvExporter
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);

        return new SubmissionCsvExporter(new \Yiggle\FormWizardBundle\Submission\Application\Receipt\SubmissionReceipts($this->calculator()), new FieldValueMapper(), $translator, new ConditionEvaluator(), commerce: new CommerceFeature(true, new FormPaymentProfile($this->paymentSettings)));
    }
}
