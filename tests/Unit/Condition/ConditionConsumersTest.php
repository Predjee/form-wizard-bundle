<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Condition;

use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\UserInterface\FieldType\Handler\CheckboxWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Infrastructure\Notification\EmailNotifier;
use Yiggle\FormWizardBundle\Submission\Application\Event\WizardSubmissionCreatedEvent;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardFlowData;
use Yiggle\FormWizardBundle\Submission\Application\Flow\WizardSubmissionCreator;
use Yiggle\FormWizardBundle\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine\WizardSubmissionFactory;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\BuildsPaymentCompletionGate;
use Yiggle\FormWizardBundle\Tests\Unit\Commerce\InMemoryFormPaymentSettings;

final class ConditionConsumersTest extends TestCase
{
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
        $resolver = new \Yiggle\FormWizardBundle\Submission\Application\Receipt\ReceiptResolver($this->calculator());
        self::assertSame(1000, $resolver->fromSessionWithPost($wizard, $saved, [
            'first' => [],
        ])->getTotalCents());
    }

    public function testCsvKeepsHiddenColumnsEmptyIncludingRepeatableGroups(): void
    {
        $wizard = $this->wizard();
        $submission = new WizardSubmission('submission');
        $submission->setForm($wizard);
        $submission->setData($this->answers());
        $submission->setStatus(SubmissionStatus::Completed);
        $exporter = new SubmissionCsvExporter($this->calculator(), new FieldValueMapper(), $this->translator(), new ConditionEvaluator(), commerce: new CommerceFeature(true, new FormPaymentProfile($this->paymentSettings)));
        $headers = $exporter->buildHeaders($wizard);
        $rows = $exporter->rowsForSubmission($wizard, $submission);
        self::assertContains('Extra', $headers);
        self::assertContains('People - Name', $headers);
        self::assertCount(1, $rows);
        self::assertSame('', $rows[0]['Extra']);
        self::assertSame('', $rows[0]['Details']);
        self::assertSame('', $rows[0]['Email']);
        self::assertSame('', $rows[0]['People - Name']);
        self::assertSame('', $rows[0]['People - yiggle_form_wizard.export.row_price']);
        self::assertSame('10,00', $rows[0]['yiggle_form_wizard.export.total_paid']);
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
        $submission = new WizardSubmission('submission');
        $submission->setForm($wizard);
        $submission->setData($this->answers());
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(static function (TemplatedEmail $email): bool {
            self::assertSame('admin@example.test', $email->getTo()[0]->getAddress());
            self::assertSame(['Gate'], array_column($email->getContext()['fields'], 'label'));

            return true;
        }));
        $notifier = new EmailNotifier($mailer, new FieldValueMapper(), $this->translator(), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $this->createStub(\Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface::class));
        $notifier->notify($wizard, $submission);
    }

    public function testCompletionRemovesStaleHiddenAnswersFromAllStepsBeforeSavingAndEvents(): void
    {
        $wizard = $this->wizard();
        $data = new WizardFlowData();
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
        $repository = $this->createMock(WizardSubmissionRepositoryInterface::class);
        $repository->expects(self::once())->method('save')->with(self::callback(static function (WizardSubmission $submission) use ($expected): bool {
            self::assertSame($expected, $submission->getData());
            self::assertSame(1000, $submission->getTotalAmountCents());

            return true;
        }));
        $events = $this->createMock(EventDispatcherInterface::class);
        $events->expects(self::once())->method('dispatch')->with(self::callback(static fn (WizardSubmissionCreatedEvent $event): bool => $event->payload === $expected));
        $creator = new WizardSubmissionCreator(new RequestStack(), $this->createStub(ReturnUrlServiceInterface::class), $this->calculator(), $repository, new WizardSubmissionFactory(), $events, new ConditionEvaluator(), $this->paymentCompletionGate($this->createStub(WizardPaymentInitiatorInterface::class), $this->paymentSettings));
        $result = $creator->create($wizard, $data, 'EUR');
        self::assertTrue($result['held']);
        self::assertArrayHasKey('paid', $data->steps['second']);
    }

    private function calculator(): PriceCalculator
    {
        return new PriceCalculator(new WizardFieldTypeRegistry(new ServiceLocator([
            CheckboxWithPriceFieldTypeHandler::KEY => fn (): CheckboxWithPriceFieldTypeHandler => new CheckboxWithPriceFieldTypeHandler($this->translator()),
        ])), new ConditionEvaluator(), paymentSettings: $this->paymentSettings);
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

    private function wizard(): WizardForm
    {
        $wizard = new WizardForm('wizard');
        $wizard->setTitle('Registration');
        $this->paymentSettings->save($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, fixedAmount: '10.00'));
        $first = new WizardStep('first');
        $wizard->addStep($first);
        $this->field($first, 'gate', 'Gate', 'checkbox', 0);
        $second = new WizardStep('second');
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

    private function field(WizardStep $step, string $name, string $label, string $type, int $position): WizardStepField
    {
        $field = new WizardField($name);
        $field->setName($name);
        $field->setLabel($label);
        $field->setType($type);
        $link = new WizardStepField($step, $field);
        $link->setPosition($position);
        $step->addStepField($link);

        return $link;
    }
}
