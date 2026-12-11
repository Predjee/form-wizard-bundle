<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Application\PaymentCompletionGate;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Payment\PaymentLookup;

/**
 * Counterpart of CommerceDisabledFunctionalTest: with commerce enabled the same priced form is held until paid.
 */
final class CommercePaidFlowFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testPricedFormIsPaidThroughTheFakeProviderAndCompletes(): void
    {
        self::assertInstanceOf(PaymentCompletionGate::class, self::getContainer()->get(CompletionGateInterface::class));
        $this->paidWizard();

        $crawler = $this->client->request('GET', '/_hive/form/priced');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[only][name]' => 'Ann',
            'hive_flow[only][tshirt]' => '1',
        ]));

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::AwaitingPayment, $submission->getStatus());
        self::assertSame(1250, $submission->getTotalAmountMinor());
        self::assertSame(PaymentStatus::Open, $this->payments()->latestOf($submission)?->getStatus());

        $checkoutUrl = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/_hive/fake-payment/', $checkoutUrl);
        $crawler = $this->client->request('GET', $checkoutUrl);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Paid')->form());
        self::assertResponseStatusCodeSame(303);

        $this->client->followRedirect();
        self::assertResponseRedirects('http://localhost/_hive/form/priced');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('button[name$="[finish]"]');

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
        self::assertSame(PaymentStatus::Completed, $this->payments()->latestOf($submission)?->getStatus());
        self::assertSame(1250, $this->payments()->latestOf($submission)->getAmountMinor());
    }

    private function onlySubmission(): Submission
    {
        $this->em->clear();
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0];
    }

    private function paidWizard(): void
    {
        $this->client->disableReboot();
        $hiveForm = new Form('priced');
        $hiveForm->rename('Priced');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS)));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableCustomerMails(true));
        $step = new Step('only');
        $step->retitle('Only');
        $hiveForm->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['text', []],
            'tshirt' => ['checkbox_with_price', [
                'price' => '12.50',
            ]],
        ] as $name => [$type, $config]) {
            $field = new Field($name . '-field');
            $field->rename($name);
            $field->relabel(ucfirst($name));
            $field->changeType($type);
            $field->configure($config);
            $link = new StepField($step, $field);
            $link->placeAt($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $this->em->persist($hiveForm);
        $this->em->flush();
    }
}
