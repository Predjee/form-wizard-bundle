<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Metadata;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Admin\View\ViewBuilderFactoryInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\FormAdmin;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\CommerceFormMetadataVisitor;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;

final class CommerceFormMetadataVisitorTest extends TestCase
{
    public function testHidesNestedReceiptFieldsWhenCommerceIsDisabled(): void
    {
        $form = $this->emailForm();

        new CommerceFormMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        $section = $form->getItems()['admin_mail'];
        self::assertInstanceOf(SectionMetadata::class, $section);
        $receipt = $section->getItems()['includeReceiptInAdminMail'];
        self::assertInstanceOf(FieldMetadata::class, $receipt);
        self::assertSame('false', $receipt->getVisibleCondition());
        self::assertFalse($receipt->isRequired());
        self::assertNull($section->getItems()['adminMailSubject']->getVisibleCondition());
    }

    public function testHidesThePaymentMailSection(): void
    {
        $form = new FormMetadata();
        $form->setKey(FormAdminKeys::FORM_EMAIL);
        $form->addItem(new SectionMetadata('payment_mails'));

        new CommerceFormMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        self::assertSame('false', $form->getItems()['payment_mails']->getVisibleCondition());
    }

    public function testLeavesTheSettingsFormAloneAsPaymentHasItsOwnTab(): void
    {
        $mode = new FieldMetadata('paymentMode');
        $form = new FormMetadata();
        $form->setKey(FormAdminKeys::FORM_DETAILS);
        $form->addItem($mode);

        new CommerceFormMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        self::assertNull($mode->getVisibleCondition());
    }

    public function testLeavesFormsAloneWhenCommerceIsEnabled(): void
    {
        $form = $this->emailForm();

        new CommerceFormMetadataVisitor(new CommerceFeature(true))->visitFormMetadata($form, 'en');

        $section = $form->getItems()['admin_mail'];
        self::assertInstanceOf(SectionMetadata::class, $section);
        self::assertNull($section->getItems()['includeReceiptInAdminMail']->getVisibleCondition());
    }

    public function testAdminTellsTheJavascriptWhetherCommerceIsEnabled(): void
    {
        $admin = new FormAdmin($this->createStub(ViewBuilderFactoryInterface::class), new TestSecurityChecker(), new CommerceFeature(false));

        self::assertSame([
            'commerceEnabled' => false,
        ], $admin->getConfig());
    }

    private function emailForm(): FormMetadata
    {
        $receipt = new FieldMetadata('includeReceiptInAdminMail');
        $receipt->setRequired(true);
        $section = new SectionMetadata('admin_mail');
        $section->addItem(new FieldMetadata('adminMailSubject'));
        $section->addItem($receipt);
        $form = new FormMetadata();
        $form->setKey(FormAdminKeys::FORM_EMAIL);
        $form->addItem($section);

        return $form;
    }
}
