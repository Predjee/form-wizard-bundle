<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Infrastructure\Console\DebugHiveCommand;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistryInterface;
use Yiggle\Hive\Payment\Infrastructure\Console\PaymentProvidersDebugSection;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class HiveCommandsFunctionalTest extends FunctionalTestCase
{
    public function testValidateSucceedsWithoutForms(): void
    {
        $tester = $this->tester('yiggle:hive:validate');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('There are no forms.', $tester->getDisplay());
    }

    public function testValidateReportsValidAndBrokenForms(): void
    {
        $this->persistForm('valid', 'Valid form', 'text');
        $this->persistForm('broken', 'Broken form', 'nope');

        $tester = $this->tester('yiggle:hive:validate');

        self::assertSame(Command::FAILURE, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('Valid form (valid)', $display);
        self::assertStringContainsString('Broken form (broken)', $display);
        self::assertStringContainsString('has the unknown type "nope"', $display);
        self::assertStringContainsString('1 of 2 forms have problems.', $display);
    }

    public function testValidateChecksASingleForm(): void
    {
        $this->persistForm('valid', 'Valid form', 'text');
        $this->persistForm('broken', 'Broken form', 'nope');

        $tester = $this->tester('yiggle:hive:validate');

        self::assertSame(Command::SUCCESS, $tester->execute([
            '--form' => 'valid',
        ]));
        self::assertStringContainsString('All 1 forms are valid.', $tester->getDisplay());
    }

    public function testValidateFailsForAnUnknownForm(): void
    {
        $tester = $this->tester('yiggle:hive:validate');

        self::assertSame(Command::FAILURE, $tester->execute([
            '--form' => 'missing',
        ]));
        self::assertStringContainsString('No form with UUID "missing".', $tester->getDisplay());
    }

    public function testDebugShowsRegisteredServicesAndConfiguration(): void
    {
        $tester = $this->tester('debug:hive');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        foreach (['Field types', 'Payment providers', 'Configuration (yiggle_hive)'] as $section) {
            self::assertStringContainsString($section, $display);
        }
        self::assertMatchesRegularExpression('/^\s*text\s/m', $display);
        self::assertMatchesRegularExpression('/^\s*fake\s+\S+\s+yes\s*$/m', $display);
    }

    public function testDebugMasksSecrets(): void
    {
        $container = static::getContainer();
        /** @var FieldTypeRegistryInterface $fieldTypes */
        $fieldTypes = $container->get(FieldTypeRegistryInterface::class);
        /** @var PaymentProviderRegistryInterface $providers */
        $providers = $container->get(PaymentProviderRegistryInterface::class);

        $tester = new CommandTester(new DebugHiveCommand(fieldTypes: $fieldTypes, sections: [new PaymentProvidersDebugSection($providers)], config: [
            'payment' => [
                'mollie' => [
                    'api_key' => 'live_very_secret',
                    'enabled' => true,
                ],
            ],
            'webhooks' => [
                'secret' => 'signing-secret',
            ],
            'empty' => [
                'secret' => '',
            ],
        ]));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringNotContainsString('live_very_secret', $display);
        self::assertStringNotContainsString('signing-secret', $display);
        self::assertSame(2, substr_count($display, '******'));
    }

    private function tester(string $name): CommandTester
    {
        return new CommandTester(new Application(static::$kernel ?? self::bootKernel())->find($name));
    }

    private function persistForm(string $uuid, string $title, string $fieldType): void
    {
        $form = new Form($uuid);
        $form->rename($title);
        $form->changeMailSettings($form->getMailSettings()->withDisableAdminMails(true));
        $form->changeMailSettings($form->getMailSettings()->withDisableCustomerMails(true));
        $step = new Step($uuid . '-step');
        $step->retitle('Step');
        $form->addStep($step);
        $field = new Field($uuid . '-field');
        $field->rename('name');
        $field->relabel('Name');
        $field->changeType($fieldType);
        $step->addStepField(new StepField($step, $field, $uuid . '-link'));

        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->flush();
    }
}
