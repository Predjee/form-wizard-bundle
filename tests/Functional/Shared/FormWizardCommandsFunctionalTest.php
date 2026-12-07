<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\Hive\Commerce\Infrastructure\Console\PaymentProvidersDebugSection;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Form\Infrastructure\Console\DebugFormWizardCommand;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class FormWizardCommandsFunctionalTest extends FunctionalTestCase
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
        /** @var WizardFieldTypeRegistryInterface $fieldTypes */
        $fieldTypes = $container->get(WizardFieldTypeRegistryInterface::class);
        /** @var PaymentProviderRegistryInterface $providers */
        $providers = $container->get(PaymentProviderRegistryInterface::class);

        $tester = new CommandTester(new DebugFormWizardCommand(fieldTypes: $fieldTypes, sections: [new PaymentProvidersDebugSection($providers)], config: [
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

    public function testListShowsOnlyTheYiggleHiveNames(): void
    {
        $tester = $this->tester('list');
        $tester->execute([
            'namespace' => 'yiggle',
        ]);

        self::assertStringContainsString('yiggle:hive:check', $tester->getDisplay());
        self::assertStringNotContainsString('form-wizard', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function oldCommandNames(): iterable
    {
        yield 'check' => ['yiggle:form-wizard:check', 'yiggle:hive:check'];
        yield 'purge uploads' => ['yiggle:form-wizard:purge-uploads', 'yiggle:hive:purge-uploads'];
    }

    #[DataProvider('oldCommandNames')]
    #[IgnoreDeprecations]
    public function testOldNameRunsTheCommandAndNamesTheNewOne(string $oldName, string $newName): void
    {
        $this->expectUserDeprecationMessage(sprintf('Since yiggle/hive-bundle 0.6: The "%s" command is deprecated, use "%s" instead; it will be removed in 2.0.', $oldName, $newName));

        $new = $this->tester($newName);
        $old = $this->tester($oldName);

        self::assertSame($new->execute([]), $old->execute([]));
        self::assertSame(1, substr_count($old->getDisplay(), $newName));
        self::assertStringContainsString(sprintf('"%s" is deprecated and stops working in 2.0; use "%s".', $oldName, $newName), $old->getDisplay());
    }

    private function tester(string $name): CommandTester
    {
        return new CommandTester(new Application(static::$kernel ?? self::bootKernel())->find($name));
    }

    private function persistForm(string $uuid, string $title, string $fieldType): void
    {
        $form = new WizardForm($uuid);
        $form->setTitle($title);
        $form->setMailSettings($form->getMailSettings()->withDisableAdminMails(true));
        $form->setMailSettings($form->getMailSettings()->withDisableCustomerMails(true));
        $step = new WizardStep($uuid . '-step');
        $step->setTitle('Step');
        $form->addStep($step);
        $field = new WizardField($uuid . '-field');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType($fieldType);
        $step->addStepField(new WizardStepField($step, $field, $uuid . '-link'));

        $this->em->persist($field);
        $this->em->persist($form);
        $this->em->flush();
    }
}
