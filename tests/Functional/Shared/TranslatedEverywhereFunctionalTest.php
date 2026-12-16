<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Notification\Application\Mail\Port\StatusMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\SubmissionMailerInterface;
use Yiggle\Hive\Notification\Application\Mail\Type\LifecycleMailTypeRegistry;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Application\Sample\SampleSubmissionFactory;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * A form with every core field type, its page and its mails, in English and Dutch: the strict translator of the test
 * kernel fails this test for any key that the locale does not translate itself.
 */
final class TranslatedEverywhereFunctionalTest extends FunctionalTestCase
{
    private const string FORM_ID = 'every-field';

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'English' => ['en'];
        yield 'Dutch' => ['nl'];
    }

    #[DataProvider('locales')]
    public function testTheFormPageWithEveryFieldTypeIsTranslated(string $locale): void
    {
        $this->save($this->form($locale));

        $this->client->request('GET', '/_hive/form/' . self::FORM_ID);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.hive-order-summary, .hive-receipt');
    }

    #[DataProvider('locales')]
    public function testEveryMailIsTranslated(string $locale): void
    {
        $form = $this->form($locale);
        $this->save($form);
        $sample = $this->service(SampleSubmissionFactory::class)->create($form, 'ann@example.test', null);

        self::assertSame(2, $this->service(SubmissionMailerInterface::class)->sendTestMails($sample, 'office@example.test'));
        foreach ($this->service(LifecycleMailTypeRegistry::class)->all() as $type) {
            $this->service(StatusMailerInterface::class)->sendStatusMail($sample, $type);
        }
        self::assertGreaterThanOrEqual(2, \count(self::getMailerMessages()));
    }

    private function form(string $locale): Form
    {
        $form = new Form(self::FORM_ID);
        $form->rename('Every field');
        $form->changeLocale($locale);
        $form->changeMailSettings($form->getMailSettings()
            ->withFromEmail('office@example.test')
            ->withReceivers([[
                'type' => 'to',
                'email' => 'office@example.test',
            ]])
            ->withCustomerEmailToField('email')
            ->withIncludeFormCopyInAdminMail(true)
            ->withIncludeFormCopyInCustomerMail(true)
            ->withIncludeReceiptInAdminMail(true)
            ->withIncludeReceiptInCustomerMail(true));
        $step = new Step('only');
        $step->retitle('Only');
        $form->addStep($step);

        $option = [
            'value' => 'day',
            'label' => 'Day',
            'price' => '10.00',
        ];
        $priced = [
            'taxCategory' => 'standard',
            'options' => [$option],
        ];
        foreach ([
            CoreFieldType::TEXT => [],
            CoreFieldType::TEXTAREA => [],
            CoreFieldType::EMAIL => [],
            CoreFieldType::TEL => [],
            CoreFieldType::NUMBER => [],
            CoreFieldType::INTEGER => [],
            CoreFieldType::DATE => [],
            CoreFieldType::COUNTRY => [],
            CoreFieldType::CHECKBOX => [],
            CoreFieldType::CONSENT => [],
            CoreFieldType::HIDDEN => [],
            CoreFieldType::FILE_UPLOAD => [],
            CoreFieldType::CONTENT_BLOCK => [
                'content' => '<p>Read this.</p>',
            ],
            CoreFieldType::CHOICE_WITH_PRICE => $priced,
            CoreFieldType::RADIO_WITH_PRICE => $priced,
            CoreFieldType::CHECKBOX_WITH_PRICE => [
                'taxCategory' => 'standard',
                'price' => '5.00',
            ],
            CoreFieldType::QUANTITY_WITH_PRICE => [
                'taxCategory' => 'reduced',
                'price' => '2.50',
            ],
            CoreFieldType::REPEATABLE_GROUP => [
                'rowFields' => [[
                    'id' => 'row-name',
                    'type' => CoreFieldType::TEXT,
                    'name' => 'participant',
                    'label' => 'Participant',
                ]],
            ],
        ] as $type => $config) {
            $field = new Field($type . '-field');
            $field->rename($type === CoreFieldType::EMAIL ? 'email' : $type);
            $field->relabel(ucfirst(str_replace('_', ' ', $type)));
            $field->changeType($type);
            $field->configure($config);
            $step->addStepField(new StepField($step, $field));
        }

        return $form;
    }

    private function save(Form $form): void
    {
        $this->em->persist($form);
        $this->em->persist(new FormPaymentSettings($form, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS, showReceipt: true)));
        $this->em->flush();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
