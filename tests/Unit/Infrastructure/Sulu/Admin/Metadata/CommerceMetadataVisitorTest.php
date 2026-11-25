<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Infrastructure\Sulu\Admin\Metadata;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\FieldMetadata as ListFieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadata;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\FormAdmin;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Metadata\CommerceMetadataVisitor;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;

final class CommerceMetadataVisitorTest extends TestCase
{
    public function testHidesNestedPaymentFieldsWhenCommerceIsDisabled(): void
    {
        $form = $this->detailsForm();

        new CommerceMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        $section = $form->getItems()['payment'];
        self::assertInstanceOf(SectionMetadata::class, $section);
        $paymentMode = $section->getItems()['paymentMode'];
        self::assertInstanceOf(FieldMetadata::class, $paymentMode);
        self::assertSame('false', $paymentMode->getVisibleCondition());
        self::assertFalse($paymentMode->isRequired());
        self::assertNull($section->getItems()['title']->getVisibleCondition());
    }

    public function testHidesThePaymentMailSection(): void
    {
        $form = new FormMetadata();
        $form->setKey(FormWizardKeys::FORM_EMAIL);
        $form->addItem(new SectionMetadata('payment_mails'));

        new CommerceMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        self::assertSame('false', $form->getItems()['payment_mails']->getVisibleCondition());
    }

    public function testLeavesFormsAloneWhenCommerceIsEnabled(): void
    {
        $form = $this->detailsForm();

        new CommerceMetadataVisitor(new CommerceFeature(true))->visitFormMetadata($form, 'en');

        $section = $form->getItems()['payment'];
        self::assertInstanceOf(SectionMetadata::class, $section);
        self::assertNull($section->getItems()['paymentMode']->getVisibleCondition());
    }

    public function testRemovesTotalColumnAndAwaitingPaymentFilter(): void
    {
        $status = new ListFieldMetadata('status');
        $status->setFilterTypeParameters([
            'options' => [
                'completed' => 'Completed',
                'awaiting_payment' => 'Awaiting payment',
            ],
        ]);
        $list = new ListMetadata();
        $list->addField(new ListFieldMetadata('total'));
        $list->addField($status);

        new CommerceMetadataVisitor(new CommerceFeature(false))->visitListMetadata($list, FormWizardKeys::LIST_KEY_SUBMISSIONS, 'en');

        self::assertSame(['status'], array_keys($list->getFields()));
        self::assertSame([
            'options' => [
                'completed' => 'Completed',
            ],
        ], $status->getFilterTypeParameters());
    }

    public function testAdminTellsTheJavascriptWhetherCommerceIsEnabled(): void
    {
        $admin = new FormAdmin($this->createStub(ViewBuilderFactoryInterface::class), new TestSecurityChecker(), new CommerceFeature(false));

        self::assertSame([
            'commerceEnabled' => false,
        ], $admin->getConfig());
    }

    private function detailsForm(): FormMetadata
    {
        $mode = new FieldMetadata('paymentMode');
        $mode->setRequired(true);
        $section = new SectionMetadata('payment');
        $section->addItem(new FieldMetadata('title'));
        $section->addItem($mode);
        $form = new FormMetadata();
        $form->setKey(FormWizardKeys::FORM_DETAILS);
        $form->addItem($section);

        return $form;
    }
}
