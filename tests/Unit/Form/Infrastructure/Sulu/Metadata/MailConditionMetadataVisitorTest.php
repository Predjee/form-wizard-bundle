<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Metadata;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionFieldTypes;
use Yiggle\FormWizardBundle\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\MailConditionMetadataVisitor;

final class MailConditionMetadataVisitorTest extends TestCase
{
    public function testReceiversAndTextBlocksGetTheRuleBuilder(): void
    {
        $form = new FormMetadata();
        $form->setKey('fw_form_email');
        $section = new SectionMetadata('customer_mail');
        $form->addItem($section);
        foreach ([
            'receivers' => 'receiver',
            'customerTextBlocks' => 'text_block',
            'other' => 'other',
        ] as $name => $typeName) {
            $block = new FieldMetadata($name);
            $block->setType('block');
            $type = new FormMetadata();
            $type->setKey($typeName);
            $block->addType($type);
            $section->addItem($block);
        }

        $visitor = new MailConditionMetadataVisitor(new ConditionFieldMetadataFactory(new ConditionFieldTypes(new WizardFieldTypeRegistry(new ServiceLocator([]))), $this->createStub(TranslatorInterface::class)));
        $visitor->visitFormMetadata($form, 'en');
        $visitor->visitFormMetadata($form, 'en');

        $items = $section->getItems();
        foreach ([
            'receivers' => 'receiver',
            'customerTextBlocks' => 'text_block',
        ] as $name => $scope) {
            self::assertInstanceOf(FieldMetadata::class, $items[$name]);
            $conditions = $items[$name]->getTypes()[$name === 'receivers' ? 'receiver' : 'text_block']->getItems()['conditions'];
            self::assertInstanceOf(FieldMetadata::class, $conditions);
            self::assertSame('fw_condition', $conditions->getType());
            self::assertSame($scope, $conditions->getOptions()['scope']->getValue());
        }
        self::assertInstanceOf(FieldMetadata::class, $items['other']);
        self::assertSame([], $items['other']->getTypes()['other']->getItems());
    }
}
