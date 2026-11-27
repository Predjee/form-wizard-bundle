<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Form\Infrastructure\Sulu\Reference;

use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ReferenceBundle\Domain\Repository\ReferenceRepositoryInterface;
use Sulu\Content\Application\ContentResolver\Value\Reference;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Content\WizardSelectionPropertyResolver;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Reference\WizardFormReferences;

final class WizardFormReferencesTest extends TestCase
{
    public function testTheSelectionPropertyReferencesTheForm(): void
    {
        $references = (new WizardSelectionPropertyResolver())->resolve('form-uuid', 'nl')->getReferences();

        self::assertCount(1, $references);
        self::assertInstanceOf(Reference::class, $references[0]);
        self::assertSame('form-uuid', $references[0]->getResourceId());
        self::assertSame(FormAdminKeys::RESOURCE_KEY, $references[0]->getResourceKey());
    }

    public function testAnEmptySelectionReferencesNothing(): void
    {
        self::assertSame([], (new WizardSelectionPropertyResolver())->resolve(null, 'nl')->getReferences());
    }

    public function testOneEntryPerReferencingResourceAcrossLocalesAndStages(): void
    {
        $repository = $this->createMock(ReferenceRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findFlatBy')
            ->with([
                'resourceKey' => FormAdminKeys::RESOURCE_KEY,
                'resourceId' => 'form-uuid',
            ])
            ->willReturn([
                [
                    'referenceResourceKey' => 'pages',
                    'referenceResourceId' => 'p1',
                    'referenceTitle' => 'Inschrijven',
                ],
                [
                    'referenceResourceKey' => 'pages',
                    'referenceResourceId' => 'p1',
                    'referenceTitle' => 'Register',
                ],
                [
                    'referenceResourceKey' => 'snippets',
                    'referenceResourceId' => 's1',
                    'referenceTitle' => 'Footer',
                ],
                [
                    'referenceResourceKey' => 'pages',
                    'referenceResourceId' => 'p2',
                ],
            ]);

        self::assertSame([
            [
                'id' => 'p1',
                'resourceKey' => 'pages',
                'title' => 'Inschrijven',
            ],
            [
                'id' => 's1',
                'resourceKey' => 'snippets',
                'title' => 'Footer',
            ],
        ], (new WizardFormReferences($repository))->referencingResources('form-uuid'));
    }

    public function testWithoutTheReferenceBundleNothingIsReferenced(): void
    {
        self::assertSame([], (new WizardFormReferences())->referencingResources('form-uuid'));
    }
}
