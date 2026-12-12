<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\Application\Export;

use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;
use Yiggle\Hive\Tests\Support\Submission\FieldValueMappers;
use Yiggle\Hive\Tests\Support\Tax\VatFormFixture;

final class VatExportTest extends TestCase
{
    use VatFormFixture;

    private const string TOTAL = 'yiggle_hive.submission.csv.total_paid';

    private const string EXCL_VAT = 'yiggle_hive.submission.csv.total_excl_vat';

    private const string VAT = 'yiggle_hive.submission.csv.vat';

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

    public function testAFreeFormHasNoAmountColumns(): void
    {
        $headers = $this->exporter()->buildHeaders(new Form('free'));

        self::assertNotContains(self::EXCL_VAT, $headers);
        self::assertNotContains(self::VAT, $headers);
    }

    public function testAFormPaidOfflineExportsWhatIsOwedWithoutAPaymentStatus(): void
    {
        $form = $this->form();
        $exporter = $this->exporter();

        $headers = $exporter->buildHeaders($form);
        self::assertContains('yiggle_hive.submission.csv.total', $headers);
        self::assertNotContains(self::TOTAL, $headers);
        self::assertNotContains('yiggle_hive.submission.csv.status', $headers);

        $row = $exporter->rowsForSubmission($form, $this->submission($form, SubmissionStatus::Completed))[0];
        self::assertSame('20,55', $row['yiggle_hive.submission.csv.total']);
    }

    private function paidForm(): Form
    {
        $form = $this->form();
        $this->paymentSettings->save($form, new PaymentSettings(PaymentMode::Online));

        return $form;
    }

    private function submission(Form $form, SubmissionStatus $status): Submission
    {
        $submission = new Submission($form, 'submission');
        $submission->recordAnswers($this->data(), SearchText::none(), AnswerKeys::none());
        \Yiggle\Hive\Tests\Support\Submission\SubmissionStatuses::put($submission, $status);

        return $submission;
    }

    private function exporter(): SubmissionCsvExporter
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);

        return new SubmissionCsvExporter(new \Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts($this->calculator()), FieldValueMappers::core(), $translator, new ConditionEvaluator(), new \Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])), payments: PaymentProfiles::of($this->paymentSettings));
    }
}
