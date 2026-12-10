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

        $crawler = $this->client->request('GET', '/_wizard/priced');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[only][name]' => 'Ann',
            'wizard_flow[only][tshirt]' => '1',
        ]));

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::AwaitingPayment, $submission->getStatus());
        self::assertSame(1250, $submission->getTotalAmountCents());
        self::assertSame(PaymentStatus::Open, $this->payments()->latestOf($submission)?->getStatus());

        $checkoutUrl = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/_wizard/fake-payment/', $checkoutUrl);
        $crawler = $this->client->request('GET', $checkoutUrl);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Paid')->form());
        self::assertResponseStatusCodeSame(303);

        $this->client->followRedirect();
        self::assertResponseRedirects('http://localhost/_wizard/priced');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('button[name$="[finish]"]');

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
        self::assertSame(PaymentStatus::Completed, $this->payments()->latestOf($submission)?->getStatus());
        self::assertSame(1250, $this->payments()->latestOf($submission)->getAmountCents());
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
        $wizard = new Form('priced');
        $wizard->setTitle('Priced');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Online, paymentProvider: FakePaymentProvider::ALIAS)));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $step = new Step('only');
        $step->setTitle('Only');
        $wizard->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['text', []],
            'tshirt' => ['checkbox_with_price', [
                'price' => '12.50',
            ]],
        ] as $name => [$type, $config]) {
            $field = new Field($name . '-field');
            $field->setName($name);
            $field->setLabel(ucfirst($name));
            $field->setType($type);
            $field->setConfig($config);
            $link = new StepField($step, $field);
            $link->setPosition($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $this->em->persist($wizard);
        $this->em->flush();
    }
}
