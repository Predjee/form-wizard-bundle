<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Kind;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\FormWizardBundle\Form\Application\Kind\DefaultFormKind;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindRegistry;
use Yiggle\FormWizardBundle\Form\Application\Kind\RequiredStep;
use Yiggle\FormWizardBundle\Form\Application\Kind\UnknownFormKind;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopFormKind;

final class FormKindRegistryTest extends TestCase
{
    public function testTheBundlesKindIsAlwaysThereAndOffersEveryFieldType(): void
    {
        $registry = new FormKindRegistry();

        self::assertTrue($registry->has(DefaultFormKind::KEY));
        self::assertSame([DefaultFormKind::KEY], array_keys($registry->all()));
        self::assertTrue($registry->allowsFieldType(new WizardForm(), 'anything'));
    }

    public function testAKindLimitsTheFieldTypesOfItsForms(): void
    {
        $registry = $this->registry();
        $form = (new WizardForm())->setKind(WorkshopFormKind::KEY);

        self::assertSame([DefaultFormKind::KEY, WorkshopFormKind::KEY], array_keys($registry->all()));
        self::assertTrue($registry->allowsFieldType($form, 'email'));
        self::assertFalse($registry->allowsFieldType($form, 'choice_with_price'));
    }

    public function testAFormOfAKindThatIsNoLongerInstalledKeepsItsFields(): void
    {
        $form = (new WizardForm())->setKind('uninstalled');

        self::assertNull($this->registry()->of($form));
        self::assertTrue($this->registry()->allowsFieldType($form, 'choice_with_price'));
    }

    public function testAnUnknownKindCannotBeUsed(): void
    {
        $this->expectException(UnknownFormKind::class);

        $this->registry()->get('uninstalled');
    }

    public function testARequiredStepNeedsAStableKeyAndATitle(): void
    {
        foreach ([['Participant', 'Participant'], ['participant', ' ']] as [$key, $title]) {
            try {
                new RequiredStep($key, $title);
                self::fail(\sprintf('The required step "%s" was accepted.', $key));
            } catch (\InvalidArgumentException) {
            }
        }

        self::assertSame('participant', (new RequiredStep('participant', 'Participant'))->key);
    }

    private function registry(): FormKindRegistry
    {
        return new FormKindRegistry(new ServiceLocator([
            WorkshopFormKind::KEY => static fn (): WorkshopFormKind => new WorkshopFormKind(),
        ]));
    }
}
