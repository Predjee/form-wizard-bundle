<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Application\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormStructureSynchronizer;
use Yiggle\FormWizardBundle\Form\Application\Admin\StepFieldRemoverInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAggregateUpdater;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Form\UserInterface\Admin\Resource\WizardFormResource;

final class WizardPublicationTest extends TestCase
{
    #[DataProvider('publicationUpdates')]
    public function testAdminPublicationUpdates(bool $initial, ?bool $input, bool $expected): void
    {
        $wizard = new WizardForm('wizard');
        self::assertTrue($wizard->isPublished());
        $wizard->setPublished($initial);
        $updater = new WizardFormAggregateUpdater(
            new FormStructureSynchronizer($this->createStub(WizardFormRepositoryInterface::class), $this->createStub(StepFieldRemoverInterface::class)),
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
