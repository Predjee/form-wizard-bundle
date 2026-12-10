<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Application\Admin\Overview;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Yiggle\Hive\Form\Application\Admin\Overview\FormWarnings;
use Yiggle\Hive\Form\Application\Admin\Overview\OverviewWarning;
use Yiggle\Hive\Form\Application\Validation\FormDefinitionValidator;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\AvailabilitySettings;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;

final class FormWarningsTest extends TestCase
{
    private const string PREFIX = 'yiggle_hive.form.overview.warnings.';

    public function testAnOnlineFormWithReceiversOnlyWarnsAboutItsEmptyStep(): void
    {
        $form = $this->form();
        $form->setMailSettings($form->getMailSettings()->withReceivers([[
            'type' => 'to',
            'email' => 'office@example.com',
        ]]));
        $form->addStep(new Step('step'));

        self::assertSame([self::PREFIX . 'step_problems'], $this->keys($form));
    }

    public function testEveryProblemLinksToWhereItIsFixed(): void
    {
        $form = $this->form();
        $form->setPublished(false);
        $form->setAvailabilitySettings(new AvailabilitySettings(openUntil: new \DateTimeImmutable('2026-05-31 23:59:59')));

        $warnings = $this->warnings($form);

        self::assertSame(
            [self::PREFIX . 'draft', self::PREFIX . 'no_steps', self::PREFIX . 'closed'],
            array_map(static fn (OverviewWarning $warning): string => $warning->key, $warnings),
        );
        self::assertSame(
            [['settings', 'form.general'], ['steps', null], ['settings', 'form.registering']],
            array_map(static fn (OverviewWarning $warning): array => [$warning->tab, $warning->section], $warnings),
        );
    }

    public function testProblemsInTheStepsAreCounted(): void
    {
        $form = $this->form();
        $form->setMailSettings($form->getMailSettings()->withDisableAdminMails(true));
        $form->addStep(new Step('one'));
        $form->addStep(new Step('two'));

        $warnings = $this->warnings($form);

        self::assertCount(1, $warnings);
        self::assertSame([
            'count' => 2,
        ], $warnings[0]->parameters);
    }

    public function testAClosingDateStillAheadIsNoWarning(): void
    {
        $form = $this->form();
        $form->setMailSettings($form->getMailSettings()->withDisableAdminMails(true));
        $form->setAvailabilitySettings(new AvailabilitySettings(openUntil: new \DateTimeImmutable('2026-06-02')));

        self::assertNotContains(self::PREFIX . 'closed', $this->keys($form));
    }

    private function form(): Form
    {
        $form = new Form('Overview');
        $form->setPublished(true);

        return $form;
    }

    /**
     * @return list<string>
     */
    private function keys(Form $form): array
    {
        return array_map(static fn (OverviewWarning $warning): string => $warning->key, $this->warnings($form));
    }

    /**
     * @return list<OverviewWarning>
     */
    private function warnings(Form $form): array
    {
        $validator = new FormDefinitionValidator($this->createStub(FieldTypeRegistryInterface::class));

        return new FormWarnings($validator, new MockClock('2026-06-01 12:00:00'))->warnings($form);
    }
}
