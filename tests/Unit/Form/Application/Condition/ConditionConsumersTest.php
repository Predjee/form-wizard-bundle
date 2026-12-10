<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\Condition;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Application\PaymentInitiatorInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Application\Flow\SubmissionCreator;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\Domain\Event\SubmissionCreatedEvent;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Submission\Infrastructure\Doctrine\SubmissionFactory;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler;
use Yiggle\Hive\Tests\Support\Notification\BuildsSubmissionMailer;
use Yiggle\Hive\Tests\Support\Payment\BuildsPaymentCompletionGate;
use Yiggle\Hive\Tests\Support\Payment\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Payment\PaymentProfiles;

final class ConditionConsumersTest extends TestCase
{
    use BuildsSubmissionMailer;

    use BuildsPaymentCompletionGate;

    private InMemoryFormPaymentSettings $paymentSettings;

    #[\Override]
    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
    }

    public function testPricingSkipsHiddenFieldAndBasePricesButIncludesVisiblePrices(): void
    {
        $wizard = $this->wizard();
        $data = $this->answers();
        self::assertSame(1000, $this->calculator()->getReceipt($wizard, $data)->getTotalCents());
        $data['first']['gate'] = true;
        self::assertSame(6700, $this->calculator()->getReceipt($wizard, $data)->getTotalCents());
    }

    public function testReceiptPreviewReplacesCurrentStepIncludingMissingCheckboxes(): void
    {
        $wizard = $this->wizard();
        $saved = $this->answers();
        $saved['first']['gate'] = true;
        $resolver = new \Yiggle\Hive\Submission\Application\Receipt\ReceiptResolver($this->calculator());
        self::assertSame(1000, $resolver->fromSessionWithPost($wizard, $saved, [
            'first' => [],
        ])->getTotalCents());
    }

    public function testCsvKeepsHiddenColumnsEmptyIncludingRepeatableGroups(): void
    {
        $wizard = $this->wizard();
        $submission = new Submission('submission');
        $submission->setForm($wizard);
        $submission->setData($this->answers());
        $submission->setStatus(SubmissionStatus::Completed);
        $exporter = new SubmissionCsvExporter(new \Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts($this->calculator()), new FieldValueMapper(), $this->translator(), new ConditionEvaluator(), new \Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])), commerce: new CommerceFeature(true, PaymentProfiles::of($this->paymentSettings, $this->fieldTypes())));
        $headers = $exporter->buildHeaders($wizard);
        $rows = $exporter->rowsForSubmission($wizard, $submission);
        self::assertContains('Extra', $headers);
        self::assertContains('People - Name', $headers);
        self::assertCount(1, $rows);
        self::assertSame('', $rows[0]['Extra']);
        self::assertSame('', $rows[0]['Details']);
        self::assertSame('', $rows[0]['Email']);
        self::assertSame('', $rows[0]['People - Name']);
        self::assertSame('', $rows[0]['People - yiggle_hive.submission.csv.row_price']);
        self::assertSame('10,00', $rows[0]['yiggle_hive.submission.csv.total_paid']);
    }

    public function testEmailOmitsHiddenFieldsAndDoesNotUseHiddenRecipient(): void
    {
        $wizard = $this->wizard();
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->setMailSettings($wizard->getMailSettings()->withReceivers([[
            'email' => 'admin@example.test',
            'name' => 'Admin',
            'receiverType' => 'to',
            'type' => 'receiver',
        ]]));
        $submission = new Submission('submission');
        $submission->setForm($wizard);
        $submission->setData($this->answers());
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(static function (TemplatedEmail $email): bool {
            self::assertSame('admin@example.test', $email->getTo()[0]->getAddress());
            self::assertSame(['Gate'], array_column($email->getContext()['fields'], 'label'));

            return true;
        }));
        $notifier = self::submissionMailer($mailer, new FieldValueMapper(), $this->translator(), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $this->createStub(\Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface::class));
        $notifier->sendSubmissionMails($wizard, $submission);
    }

    public function testCompletionRemovesStaleHiddenAnswersFromAllStepsBeforeSavingAndEvents(): void
    {
        $wizard = $this->wizard();
        $data = new SubmissionFlowData();
        $data->steps = $this->answers();
        $data->steps['unknown'] = [
            'injected' => 'secret',
        ];
        $expected = [
            'first' => [
                'gate' => false,
            ],
            'second' => [],
        ];
        $repository = $this->createMock(SubmissionRepositoryInterface::class);
        $repository->expects(self::once())->method('save')->with(self::callback(static function (Submission $submission) use ($expected): bool {
            self::assertSame($expected, $submission->getData());
            self::assertSame(1000, $submission->getTotalAmountCents());

            return true;
        }));
        $events = $this->createMock(EventDispatcherInterface::class);
        $events->expects(self::once())->method('dispatch')->with(self::callback(static fn (SubmissionCreatedEvent $event): bool => $event->payload === $expected));
        $creator = new SubmissionCreator($this->calculator(), $repository, new SubmissionFactory(Submission::class), $events, new ConditionEvaluator(), $this->paymentCompletionGate($this->createStub(PaymentInitiatorInterface::class), $this->paymentSettings));
        $result = $creator->create($wizard, $data, 'EUR');
        self::assertTrue($result['held']);
        self::assertArrayHasKey('paid', $data->steps['second']);
    }

    private function calculator(): PriceCalculator
    {
        return new PriceCalculator($this->fieldTypes(), new ConditionEvaluator(), paymentSettings: $this->paymentSettings);
    }

    private function fieldTypes(): FieldTypeRegistry
    {
        return new FieldTypeRegistry(new ServiceLocator([
            CheckboxWithPriceFieldTypeHandler::KEY => fn (): CheckboxWithPriceFieldTypeHandler => new CheckboxWithPriceFieldTypeHandler($this->translator()),
        ]));
    }

    private function translator(): TranslatorInterface
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);

        return $translator;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function answers(): array
    {
        return [
            'first' => [
                'gate' => false,
            ],
            'second' => [
                'paid' => true,
                'details' => 'Secret details',
                'email' => 'hidden@example.test',
                'people' => [[
                    'name' => 'Secret participant',
                ]],
            ],
        ];
    }

    private function wizard(): Form
    {
        $wizard = new Form('wizard');
        $wizard->setTitle('Registration');
        $this->paymentSettings->save($wizard, new PaymentSettings(paymentMode: PaymentMode::Online, fixedAmount: '10.00'));
        $first = new Step('first');
        $wizard->addStep($first);
        $this->field($first, 'gate', 'Gate', 'checkbox', 0);
        $second = new Step('second');
        $second->setPosition(1);
        $wizard->addStep($second);
        $conditions = new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('first', 'gate'), ConditionOperator::IsChecked)]);
        $price = $this->field($second, 'paid', 'Extra', 'checkbox_with_price', 0);
        $price->setBasePrice('7.00');
        $price->getField()->setConfig([
            'price' => '50.00',
            'receiptLabel' => 'Extra',
        ]);
        $price->setConditions($conditions);
        $this->field($second, 'details', 'Details', 'text', 1)->setConditions($conditions);
        $this->field($second, 'email', 'Email', 'email', 2)->setConditions($conditions);
        $group = $this->field($second, 'people', 'People', 'wizard_repeatable_group', 3);
        $group->setConditions($conditions);
        $group->getField()->setConfig([
            'rowFields' => [[
                'name' => 'name',
                'label' => 'Name',
                'type' => 'text',
            ]],
        ]);

        return $wizard;
    }

    private function field(Step $step, string $name, string $label, string $type, int $position): StepField
    {
        $field = new Field($name);
        $field->setName($name);
        $field->setLabel($label);
        $field->setType($type);
        $link = new StepField($step, $field);
        $link->setPosition($position);
        $step->addStepField($link);

        return $link;
    }
}
