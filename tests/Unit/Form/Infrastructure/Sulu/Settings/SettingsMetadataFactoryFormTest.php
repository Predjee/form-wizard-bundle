<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;

/**
 * A collapsed section in an admin form that is no settings tab, such as the shop settings (FW-987a).
 */
final class SettingsMetadataFactoryFormTest extends TestCase
{
    public function testACollapsedSectionOfAnAdminFormOpensWithItsToggle(): void
    {
        $builder = new AdminFormBuilder();
        $business = $builder->section('business')->collapsed();
        $business->text('companyName', 'company');
        $business->text('city', 'city');
        $builder->section('notes')->text('note', 'note');

        $form = new SettingsMetadataFactory(new IdentityTranslator())->form($builder, 'shop', 'en');

        $section = $form->getItems()['business'];
        self::assertInstanceOf(SectionMetadata::class, $section);
        self::assertSame(['_open_business', 'companyName', 'city'], array_keys($section->getItems()));
        $toggle = $section->getItems()['_open_business'];
        self::assertInstanceOf(FieldMetadata::class, $toggle);
        self::assertSame(SettingsMetadataFactory::TOGGLE_TYPE, $toggle->getType());
        self::assertSame('business', $toggle->getOptions()['section']->getValue());
        self::assertSame('_open_business == true', $section->getItems()['city']->getVisibleCondition());
        self::assertSame(SettingsMetadataFactory::disabledFor('business'), $section->getItems()['city']->getDisabledCondition());

        $notes = $form->getItems()['notes'];
        self::assertInstanceOf(SectionMetadata::class, $notes);
        self::assertSame(['note'], array_keys($notes->getItems()));
    }
}
