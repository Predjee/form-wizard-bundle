<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Application\DTO\Admin\WizardFormAggregateInput;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardFieldFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardStepFieldFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Resource\WizardFormResource;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service\WizardFormAggregateUpdater;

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
