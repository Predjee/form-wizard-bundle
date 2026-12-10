<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\WizardMount;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Submission\UserInterface\WizardMount\HybridWizardMountResolver;
use Yiggle\Hive\Submission\UserInterface\WizardMount\WizardMount;

final class HybridWizardMountResolverTest extends TestCase
{
    public function testFindsAWizardInAPropertyAndInBlocks(): void
    {
        $signUp = new WizardForm('sign-up');
        $feedback = new WizardForm('feedback');

        $mounts = new HybridWizardMountResolver()->resolve([
            'content' => [
                'title' => 'Walk',
                'wizard' => $signUp,
                'blocks' => [
                    [
                        '_id' => 'block-1',
                        'type' => 'wizard',
                        'wizard' => $signUp,
                    ],
                    [
                        '_id' => 'block-2',
                        'type' => 'wizard',
                        'settings' => [
                            'wizard' => $feedback,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertEquals([
            new WizardMount('wizard', 'sign-up'),
            new WizardMount('block-1', 'sign-up'),
            new WizardMount('block-2', 'feedback'),
        ], $mounts);
    }

    public function testIgnoresOtherObjectsWithAUuid(): void
    {
        $media = new class() {
            public function getUuid(): string
            {
                return 'media';
            }
        };

        self::assertSame([], new HybridWizardMountResolver()->resolve([
            'content' => [
                'image' => $media,
            ],
        ]));
    }

    public function testMountsAWizardOncePerPlace(): void
    {
        $wizard = new WizardForm('sign-up');

        $mounts = new HybridWizardMountResolver()->resolve([
            'content' => [
                [
                    '_id' => 'block-1',
                    'a' => $wizard,
                    'b' => $wizard,
                ],
            ],
        ]);

        self::assertEquals([new WizardMount('block-1', 'sign-up')], $mounts);
    }

    public function testWithoutContentThereIsNothingToMount(): void
    {
        self::assertSame([], new HybridWizardMountResolver()->resolve([
            'content' => null,
        ]));
    }
}
