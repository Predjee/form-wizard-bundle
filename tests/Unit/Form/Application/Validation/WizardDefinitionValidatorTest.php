<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\Validation;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\Hive\Commerce\Application\Validation\PaymentDefinitionCheck;
use Yiggle\Hive\Commerce\Domain\Model\PaymentMode;
use Yiggle\Hive\Form\Application\Validation\WizardDefinitionValidator;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\FieldType\PriceAwareFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeHandlerInterface;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\CountryFieldTypeHandler;
use Yiggle\Hive\Tests\Support\Commerce\InMemoryFormPaymentSettings;
use Yiggle\Hive\Tests\Support\Commerce\PaymentProfiles;

final class WizardDefinitionValidatorTest extends TestCase
{
    private InMemoryFormPaymentSettings $paymentSettings;

    #[\Override]
    protected function setUp(): void
    {
        $this->paymentSettings = new InMemoryFormPaymentSettings();
    }

    public function testAValidFormHasNoProblems(): void
    {
        self::assertSame([], $this->validator()->validate($this->validForm()));
    }

    public function testAFieldWithAnUnknownTypeIsReported(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'mystery', 'nope');

        self::assertSame(['Field "mystery" in step "Details" has the unknown type "nope".'], $this->validator()->validate($form));
    }

    public function testReceiverAndMailProblemsAreReported(): void
    {
        $form = $this->validForm();
        $form->setMailSettings($form->getMailSettings()->withReceivers([[
            'type' => 'to',
            'email' => 'not-an-address',
        ]]));
        $form->setMailSettings($form->getMailSettings()->withCustomerEmailToField(null));

        self::assertSame([
            'Receiver 1 (not-an-address) is not a valid e-mail address.',
            'The mail to the customer is enabled, but no e-mail field is chosen to send it to.',
        ], $this->validator()->validate($form));

        $form->setMailSettings($form->getMailSettings()->withReceivers([]));

        self::assertContains('The mail to us is enabled, but there are no receivers.', $this->validator()->validate($form));
    }

    public function testDisabledMailsNeedNoReceivers(): void
    {
        $form = $this->validForm();
        $form->setMailSettings($form->getMailSettings()->withReceivers([]));
        $form->setMailSettings($form->getMailSettings()->withCustomerEmailToField(null));
        $form->setMailSettings($form->getMailSettings()->withDisableAdminMails(true));
        $form->setMailSettings($form->getMailSettings()->withDisableCustomerMails(true));

        self::assertSame([], $this->validator()->validate($form));
    }

    public function testOnlinePaymentWithoutProviderIsReportedOnlyWhenTheFormCostsMoney(): void
    {
        $form = $this->validForm();
        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentMode(PaymentMode::Online));
        self::assertSame([], $this->validator()->validate($form), 'A form without prices costs nothing, however it is paid.');

        $this->addField($form, 'tickets', 'priced');
        self::assertSame(['Payment is enabled, but no payment provider is chosen.'], $this->validator()->validate($form));

        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentMode(PaymentMode::Offline));
        self::assertSame([], $this->validator()->validate($form), 'Paying in cash or by transfer needs no provider.');
    }

    public function testPaymentProviderMustBeInstalledAndEnabled(): void
    {
        $form = $this->validForm();
        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentMode(PaymentMode::Online));
        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withFixedAmount('10,00'));

        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentProvider('unknown'));
        self::assertSame(['The payment provider "unknown" is not installed.'], $this->validator()->validate($form));

        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentProvider('disabled'));
        self::assertSame(['The payment provider "disabled" is not enabled.'], $this->validator()->validate($form));

        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentProvider('enabled'));
        self::assertSame([], $this->validator()->validate($form));
    }

    public function testAPriceAwareFieldCountsAsPrice(): void
    {
        $form = $this->validForm();
        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentMode(PaymentMode::Online));
        $this->paymentSettings->save($form, $this->paymentSettings->settingsFor($form)->withPaymentProvider('enabled'));
        $this->addField($form, 'tickets', 'priced');

        self::assertSame([], $this->validator()->validate($form));
    }

    public function testInvalidPricesAreReported(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'size', 'choice', [
            'options' => [
                [
                    'label' => 'Small',
                    'value' => 's',
                    'price' => 'free',
                ],
                [
                    'label' => 'Large',
                    'value' => 'l',
                    'price' => '-1',
                ],
            ],
        ]);

        self::assertSame([
            'The price of option "Small" of field "size" in step "Details" is not a number.',
            'The price of option "Large" of field "size" in step "Details" is negative.',
        ], $this->validator()->validate($form));
    }

    public function testRulesPointingToRemovedFieldsOptionsAndRowFieldsAreReported(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'size', 'choice', [
            'options' => [[
                'label' => 'Small',
                'value' => 's',
            ]],
        ]);
        $this->addField($form, 'people', 'text', [
            'rowFields' => [
                [
                    'name' => 'age',
                    'label' => 'Age',
                    'type' => 'text',
                    'conditions' => $this->rule(ConditionFieldReference::CURRENT_ROW, 'gone')->toArray(),
                ],
            ],
        ]);

        $step = new WizardStep('step-2');
        $step->setTitle('Extra');
        $step->setPosition(1);
        $step->setConditions(new ConditionSet(rules: [
            new ConditionRule(new ConditionFieldReference('step-1', 'removed'), ConditionOperator::Is, 'x'),
            new ConditionRule(new ConditionFieldReference('step-1', 'size'), ConditionOperator::Is, 'xl'),
            new ConditionRule(new ConditionFieldReference('step-1', 'size'), ConditionOperator::Is, 's'),
        ]));
        $form->addStep($step);

        self::assertSame([
            'A rule of row field "age" of field "people" in step "Details" refers to the row field "gone", which no longer exists.',
            'A rule of step "Extra" refers to the field "removed", which no longer exists.',
            'A rule of step "Extra" refers to the option "xl" of "size", which no longer exists.',
            'Step "Extra" has no fields.',
        ], $this->validator()->validate($form));
    }

    public function testEmptyStepsFieldsWithoutLabelAndGroupsWithoutRowsAreReported(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'people', CoreFieldType::REPEATABLE_GROUP);
        $this->addField($form, 'kids', CoreFieldType::REPEATABLE_GROUP, [
            'rowFields' => [[
                'name' => 'age',
                'type' => 'text',
            ]],
        ]);
        $this->stepFields($form)['email']->getField()->setLabel(null);
        $step = new WizardStep('step-2');
        $step->setTitle('Extra');
        $step->setPosition(1);
        $form->addStep($step);

        self::assertSame([
            'Field "email" in step "Details" has no label.',
            'Field "people" in step "Details" has no fields to repeat.',
            'Row field "age" of field "kids" in step "Details" has no label.',
            'Step "Extra" has no fields.',
        ], $this->validator()->validate($form));
    }

    public function testRequiredFieldsWhoseRulesContradictEachOtherAreReported(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'size', 'choice', [
            'options' => [[
                'label' => 'Small',
                'value' => 's',
            ], [
                'label' => 'Large',
                'value' => 'l',
            ]],
        ]);
        $this->addField($form, 'note', 'text', [
            'rowFields' => [[
                'name' => 'remark',
                'label' => 'Remark',
                'type' => 'text',
                'required' => true,
                'conditions' => new ConditionSet(rules: [
                    new ConditionRule(new ConditionFieldReference('step-1', 'email'), ConditionOperator::IsFilled),
                    new ConditionRule(new ConditionFieldReference('step-1', 'email'), ConditionOperator::IsEmpty),
                ])->toArray(),
            ]],
        ]);
        $this->addField($form, 'optional', 'text');
        $contradicting = new ConditionSet(rules: [
            new ConditionRule(new ConditionFieldReference('step-1', 'size'), ConditionOperator::Is, 's'),
            new ConditionRule(new ConditionFieldReference('step-1', 'size'), ConditionOperator::Is, 'l'),
        ]);
        $fields = $this->stepFields($form);
        $fields['note']->setRequired(true)->setConditions($contradicting);
        $fields['optional']->setConditions($contradicting);
        $fields['size']->setRequired(true)->setConditions(new ConditionSet('any', $contradicting->rules));

        self::assertSame([
            'Field "note" in step "Details" is required, but its visibility rules contradict each other, so it is never shown.',
            'Row field "remark" of field "note" in step "Details" is required, but its visibility rules contradict each other, so it is never shown.',
        ], $this->validator()->validate($form));
    }

    public function testReceiverConditionsAreChecked(): void
    {
        $form = $this->validForm();
        $form->setMailSettings($form->getMailSettings()->withReceivers([
            [
                'type' => 'to',
                'email' => 'office@example.com',
                'conditions' => $this->rule('step-1', 'removed')->toArray(),
            ],
        ]));

        self::assertSame(
            ['A rule of receiver 1 (office@example.com) refers to the field "removed", which no longer exists.'],
            $this->validator()->validate($form),
        );
    }

    public function testFieldsHoldingTheirRoleOnceHaveNoProblems(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'country', CoreFieldType::COUNTRY, [
            'role' => 'billing_country',
        ]);
        $this->addField($form, 'company', 'text', [
            'role' => 'company_name',
        ]);
        $this->addField($form, 'vat', 'text', [
            'role' => 'vat_number',
        ]);

        self::assertSame([], $this->validator()->validate($form));
    }

    public function testARoleIsHeldByOneFieldOnly(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'vat', 'text', [
            'role' => 'vat_number',
        ]);
        $this->addField($form, 'vat_again', 'text', [
            'role' => 'vat_number',
        ]);

        self::assertSame(
            ['Field "vat" in step "Details" and field "vat_again" in step "Details" are both used for the same details; only one field can be.'],
            $this->validator()->validate($form),
        );
    }

    public function testARoleMustFitTheFieldType(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'other_email', 'email', [
            'role' => 'billing_country',
        ]);
        $this->addField($form, 'what', 'text', [
            'role' => 'favourite_colour',
        ]);

        self::assertSame([
            'Field "other_email" in step "Details" is used for details this kind of field cannot hold.',
            'Field "what" in step "Details" is used for details this kind of field cannot hold.',
        ], $this->validator()->validate($form));
    }

    public function testARowFieldCannotHoldARole(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'people', CoreFieldType::REPEATABLE_GROUP, [
            'rowFields' => [[
                'name' => 'vat',
                'type' => 'text',
                'label' => 'VAT number',
                'role' => 'vat_number',
            ]],
        ]);

        self::assertSame(
            ['Row field "vat" of field "people" in step "Details" is used for business or tax details, which a field inside a group cannot be.'],
            $this->validator()->validate($form),
        );
    }

    public function testACountryRuleMustNameAKnownCountry(): void
    {
        $form = $this->validForm();
        $this->addField($form, 'country', CoreFieldType::COUNTRY);
        $this->addField($form, 'note', 'text');
        $this->stepFields($form)['note']->setConditions(new ConditionSet(rules: [
            new ConditionRule(new ConditionFieldReference('step-1', 'country'), ConditionOperator::IsOneOf, ['BE', 'XX']),
        ]));

        self::assertSame(
            ['A rule of field "note" in step "Details" refers to the option "XX" of "country", which no longer exists.'],
            $this->validator()->validate($form),
        );
    }

    private function validator(): WizardDefinitionValidator
    {
        $plain = $this->createStub(WizardFieldTypeHandlerInterface::class);
        $priced = $this->pricedHandler();
        $handlers = [
            'text' => $plain,
            'email' => $plain,
            'choice' => $plain,
            CoreFieldType::COUNTRY => new CountryFieldTypeHandler(new IdentityTranslator()),
            CoreFieldType::REPEATABLE_GROUP => $plain,
            'priced' => $priced,
        ];

        $fieldTypes = $this->createStub(WizardFieldTypeRegistryInterface::class);
        $fieldTypes->method('has')->willReturnCallback(static fn (string $key): bool => isset($handlers[$key]));
        $fieldTypes->method('get')->willReturnCallback(static fn (string $key): WizardFieldTypeHandlerInterface => $handlers[$key]);

        $provider = $this->createStub(PaymentProviderInterface::class);
        $providers = $this->createConfiguredStub(PaymentProviderRegistryInterface::class, [
            'all' => [
                'enabled' => $provider,
                'disabled' => $provider,
            ],
            'enabled' => [
                'enabled' => $provider,
            ],
        ]);

        return new WizardDefinitionValidator($fieldTypes, [new PaymentDefinitionCheck($providers, $this->paymentSettings, PaymentProfiles::charges($this->paymentSettings, $fieldTypes))]);
    }

    private function pricedHandler(): WizardFieldTypeHandlerInterface
    {
        $handler = $this->createStubForIntersectionOfInterfaces([WizardFieldTypeHandlerInterface::class, PriceAwareFieldTypeHandlerInterface::class]);
        self::assertInstanceOf(WizardFieldTypeHandlerInterface::class, $handler);

        return $handler;
    }

    private function validForm(): WizardForm
    {
        $form = new WizardForm('form-1');
        $form->setTitle('Registration');
        $step = new WizardStep('step-1');
        $step->setTitle('Details');
        $form->addStep($step);
        $this->addField($form, 'email', 'email');
        $form->setMailSettings($form->getMailSettings()->withReceivers([[
            'type' => 'to',
            'email' => 'office@example.com',
        ]]));
        $form->setMailSettings($form->getMailSettings()->withCustomerEmailToField('email'));

        return $form;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function addField(WizardForm $form, string $name, string $type, array $config = []): void
    {
        $step = $form->getOrderedSteps()[0];
        self::assertInstanceOf(WizardStep::class, $step);
        $field = new WizardField($name);
        $field->setName($name);
        $field->setLabel($name);
        $field->setType($type);
        $field->setConfig($config);
        $step->addStepField(new WizardStepField($step, $field, $name . '-link'));
    }

    /**
     * @return array<string, WizardStepField>
     */
    private function stepFields(WizardForm $form): array
    {
        $fields = [];
        foreach ($form->getOrderedSteps()[0]->getStepFields() as $stepField) {
            $fields[$stepField->getField()->getName()] = $stepField;
        }

        return $fields;
    }

    private function rule(string $stepUuid, string $fieldName): ConditionSet
    {
        return new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference($stepUuid, $fieldName), ConditionOperator::IsFilled)]);
    }
}
