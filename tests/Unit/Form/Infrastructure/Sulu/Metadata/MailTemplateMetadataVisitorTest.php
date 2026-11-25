<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Metadata;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\OptionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Form\Application\Mail\MailTemplateRegistry;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\MailTemplateMetadataVisitor;

final class MailTemplateMetadataVisitorTest extends TestCase
{
    public function testRegisteredTemplatesCanBeChosenByName(): void
    {
        $section = $this->visit(new MailTemplateRegistry([
            'event' => [
                'label' => 'Event mail',
                'html' => 'emails/event.html.twig',
                'text' => null,
            ],
        ]));

        $field = $section->getItems()['mailTemplate'] ?? null;
        self::assertInstanceOf(FieldMetadata::class, $field);
        self::assertSame('single_select', $field->getType());
        $values = $field->getOptions()['values'];
        self::assertInstanceOf(OptionMetadata::class, $values);
        $options = $values->getValue();
        self::assertIsArray($options);
        $choices = array_map(static fn (OptionMetadata $option): array => [$option->getName(), $option->getTitle('en')], $options);
        self::assertSame([['', 'yiggle_form_wizard.form.email.template_default'], ['event', 'Event mail']], $choices);
    }

    public function testNoChoiceWithoutRegisteredTemplates(): void
    {
        self::assertArrayNotHasKey('mailTemplate', $this->visit(new MailTemplateRegistry())->getItems());
    }

    private function visit(MailTemplateRegistry $registry): SectionMetadata
    {
        $form = new FormMetadata();
        $form->setKey('fw_form_email');
        $section = new SectionMetadata('branding');
        $form->addItem($section);

        new MailTemplateMetadataVisitor($registry, new IdentityTranslator())->visitFormMetadata($form, 'en');

        return $section;
    }
}
