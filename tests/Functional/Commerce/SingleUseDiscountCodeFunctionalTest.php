<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * A generated code of a series gives its discount once (FW-957): the visitor who pays with it holds it and uses it,
 * a later visitor gets the same message as for an unknown code.
 */
final class SingleUseDiscountCodeFunctionalTest extends FunctionalTestCase
{
    private const string INVALID = 'This discount code is not valid.';

    public function testCodeGivesTheDiscountOnceAndIsRefusedTheSecondTime(): void
    {
        $this->paidWizardWithSeriesCode('MEM-ABCDEFGHJ');

        $this->finish('mem-abcdefghj');
        $first = $this->submissions()[0];
        self::assertSame(1000, $first->getTotalAmountCents());
        $this->pay();

        $code = $this->code('MEM-ABCDEFGHJ');
        self::assertSame(1, $code->getUses());
        self::assertSame($first->getUuid(), $code->getUsedBy());
        self::assertNull($code->getHeldBy());

        $this->client->getCookieJar()->clear();
        $this->finish('MEM-ABCDEFGHJ');

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('body', self::INVALID);
        self::assertCount(1, $this->submissions());
    }

    public function testHeldCodeIsRefusedToAnotherVisitorAndFreedWhenThePaymentFails(): void
    {
        $this->paidWizardWithSeriesCode('MEM-ABCDEFGHJ');

        $this->finish('MEM-ABCDEFGHJ');
        $checkoutUrl = (string) $this->client->getResponse()->headers->get('Location');
        self::assertNotNull($this->code('MEM-ABCDEFGHJ')->getHeldBy());

        $this->client->getCookieJar()->clear();
        $this->finish('MEM-ABCDEFGHJ');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('body', self::INVALID);

        $crawler = $this->client->request('GET', $checkoutUrl);
        $this->client->submit($crawler->selectButton('Failed')->form());
        self::assertNull($this->code('MEM-ABCDEFGHJ')->getHeldBy());

        $this->client->getCookieJar()->clear();
        $this->finish('MEM-ABCDEFGHJ');
        self::assertResponseRedirects();
        self::assertCount(2, $this->submissions());
    }

    private function finish(string $code): void
    {
        $crawler = $this->client->request('GET', '/_wizard/priced');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[only][name]' => 'Ann',
            'wizard_flow[only][tshirt]' => '1',
            'wizard_flow[only][fw:discount_code]' => $code,
        ]));
    }

    private function pay(): void
    {
        $crawler = $this->client->request('GET', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->submit($crawler->selectButton('Paid')->form());
        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
    }

    private function code(string $code): DiscountCode
    {
        $this->em->clear();
        $found = $this->em->getRepository(DiscountCode::class)->findOneBy([
            'code' => $code,
        ]);
        self::assertInstanceOf(DiscountCode::class, $found);

        return $found;
    }

    /**
     * @return list<WizardSubmission>
     */
    private function submissions(): array
    {
        $this->em->clear();

        return $this->em->getRepository(WizardSubmission::class)->findBy([], [
            'createdAt' => 'ASC',
        ]);
    }

    private function paidWizardWithSeriesCode(string $code): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('priced');
        $wizard->setTitle('Priced');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(
            paymentMode: PaymentMode::Required,
            paymentProvider: FakePaymentProvider::ALIAS,
            discountCodesEnabled: true,
        )));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $step = new WizardStep('only');
        $step->setTitle('Only');
        $wizard->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['text', []],
            'tshirt' => ['checkbox_with_price', [
                'price' => '12.50',
            ]],
        ] as $name => [$type, $config]) {
            $field = new WizardField($name . '-field');
            $field->setName($name);
            $field->setLabel(ucfirst($name));
            $field->setType($type);
            $field->setConfig($config);
            $link = new WizardStepField($step, $field);
            $link->setPosition($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $series = new DiscountCodeSeries()->setName('Members')->setType(DiscountType::Fixed)->setValue(250);
        $this->em->persist($series);
        $this->em->persist($series->newCode($code));
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
