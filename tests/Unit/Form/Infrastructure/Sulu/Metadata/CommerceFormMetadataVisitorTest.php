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
    public function testHidesNestedPaymentFieldsWhenCommerceIsDisabled(): void
    {
        $form = $this->detailsForm();

        new CommerceFormMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        $section = $form->getItems()['website'];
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
        $form->setKey(FormAdminKeys::FORM_EMAIL);
        $form->addItem(new SectionMetadata('payment_mails'));

        new CommerceFormMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        self::assertSame('false', $form->getItems()['payment_mails']->getVisibleCondition());
    }

    public function testHidesThePaymentSettingsSectionAndItsMandatoryFields(): void
    {
        $mode = new FieldMetadata('paymentMode');
        $mode->setRequired(true);
        $section = new SectionMetadata('payment');
        $section->addItem($mode);
        $form = new FormMetadata();
        $form->setKey(FormAdminKeys::FORM_DETAILS);
        $form->addItem($section);

        new CommerceFormMetadataVisitor(new CommerceFeature(false))->visitFormMetadata($form, 'en');

        self::assertSame('false', $section->getVisibleCondition());
        self::assertFalse($mode->isRequired());
    }

    public function testLeavesFormsAloneWhenCommerceIsEnabled(): void
    {
        $form = $this->detailsForm();

        new CommerceFormMetadataVisitor(new CommerceFeature(true))->visitFormMetadata($form, 'en');

        $section = $form->getItems()['website'];
        self::assertInstanceOf(SectionMetadata::class, $section);
        self::assertNull($section->getItems()['paymentMode']->getVisibleCondition());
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
        $section = new SectionMetadata('website');
        $section->addItem(new FieldMetadata('title'));
        $section->addItem($mode);
        $form = new FormMetadata();
        $form->setKey(FormAdminKeys::FORM_DETAILS);
        $form->addItem($section);

        return $form;
    }
}
