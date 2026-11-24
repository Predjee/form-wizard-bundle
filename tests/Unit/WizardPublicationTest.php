<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardFieldFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFieldFactoryInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Resource\WizardFormResource;

final class WizardPublicationTest extends TestCase
{
    #[DataProvider('publicationUpdates')]
    public function testAdminPublicationUpdates(bool $initial, ?bool $input, bool $expected): void
    {
        $wizard = new WizardForm('wizard');
        self::assertTrue($wizard->isPublished());
        $wizard->setPublished($initial);
        $updater = new WizardFormAggregateUpdater(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(WizardStepFactoryInterface::class),
            $this->createStub(WizardFieldFactoryInterface::class),
            $this->createStub(WizardStepFieldFactoryInterface::class),
        );
        $updater->apply($wizard, new WizardFormAggregateInput(title: 'Wizard', published: $input));
        self::assertSame($expected, $wizard->isPublished());
        self::assertSame($expected, WizardFormResource::fromEntity($wizard)->published);
    }

    /**
     * @return iterable<string, array{bool, ?bool, bool}>
     */
    public static function publicationUpdates(): iterable
    {
        yield 'unpublish' => [true, false, false];
        yield 'publish' => [false, true, true];
        yield 'retain published' => [true, null, true];
        yield 'retain unpublished' => [false, null, false];
    }
}
