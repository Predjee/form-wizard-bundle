<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Discount;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * A generated code of a series gives its discount once: the visitor who pays with it holds it and uses it,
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
        self::assertSame(1000, $first->getTotalAmountMinor());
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
        $crawler = $this->client->request('GET', '/_hive/form/priced');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[only][name]' => 'Ann',
            'hive_flow[only][tshirt]' => '1',
            'hive_flow[only][fw:discount_code]' => $code,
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
     * @return list<Submission>
     */
    private function submissions(): array
    {
        $this->em->clear();

        return $this->em->getRepository(Submission::class)->findBy([], [
            'createdAt' => 'ASC',
        ]);
    }

    private function paidWizardWithSeriesCode(string $code): void
    {
        $this->client->disableReboot();
        $hiveForm = new Form('priced');
        $hiveForm->rename('Priced');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(
            paymentMode: PaymentMode::Online,
            paymentProvider: FakePaymentProvider::ALIAS,
            discountCodesEnabled: true,
        )));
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

        $series = new DiscountCodeSeries()->rename('Members')->changeType(DiscountType::Fixed)->changeValue(250);
        $this->em->persist($series);
        $this->em->persist($series->newCode($code));
        $this->em->persist($hiveForm);
        $this->em->flush();
    }
}
