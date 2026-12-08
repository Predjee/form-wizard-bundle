<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Infrastructure\Sulu\Settings;

use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminFormBuilder;
use Yiggle\Hive\Form\Infrastructure\Sulu\Settings\SettingsMetadataFactory;

/**
 * A collapsed section in an admin form that is no settings tab, such as the shop settings.
 */
final class SettingsMetadataFactoryFormTest extends TestCase
{
    /**
     * `collapsed()` is deprecated and does nothing (ADR 024): a host section calling it renders open.
     */
    #[IgnoreDeprecations]
    public function testACollapsedSectionOfAnAdminFormRendersOpen(): void
    {
        $builder = new AdminFormBuilder();
        $business = $builder->section('business')->collapsed();
        $business->text('companyName', 'company');
        $business->text('city', 'city');
        $builder->section('notes')->text('note', 'note');

        $form = new SettingsMetadataFactory(new IdentityTranslator())->form($builder, 'shop', 'en');

        $section = $form->getItems()['business'];
        self::assertInstanceOf(SectionMetadata::class, $section);
        self::assertSame(['companyName', 'city'], array_keys($section->getItems()));
        self::assertNull($section->getItems()['city']->getVisibleCondition());

        $notes = $form->getItems()['notes'];
        self::assertInstanceOf(SectionMetadata::class, $notes);
        self::assertSame(['note'], array_keys($notes->getItems()));
    }
}
