<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\FormMount;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\UserInterface\FormMount\FormMount;
use Yiggle\Hive\Submission\UserInterface\FormMount\HybridFormMountResolver;

final class HybridFormMountResolverTest extends TestCase
{
    public function testFindsAWizardInAPropertyAndInBlocks(): void
    {
        $signUp = new Form('sign-up');
        $feedback = new Form('feedback');

        $mounts = new HybridFormMountResolver()->resolve([
            'content' => [
                'title' => 'Walk',
                'form' => $signUp,
                'blocks' => [
                    [
                        '_id' => 'block-1',
                        'type' => 'form',
                        'form' => $signUp,
                    ],
                    [
                        '_id' => 'block-2',
                        'type' => 'form',
                        'settings' => [
                            'form' => $feedback,
                        ],
                    ],
                ],
            ],
        ]);

        self::assertEquals([
            new FormMount('form', 'sign-up'),
            new FormMount('block-1', 'sign-up'),
            new FormMount('block-2', 'feedback'),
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

        self::assertSame([], new HybridFormMountResolver()->resolve([
            'content' => [
                'image' => $media,
            ],
        ]));
    }

    public function testMountsAWizardOncePerPlace(): void
    {
        $form = new Form('sign-up');

        $mounts = new HybridFormMountResolver()->resolve([
            'content' => [
                [
                    '_id' => 'block-1',
                    'a' => $form,
                    'b' => $form,
                ],
            ],
        ]);

        self::assertEquals([new FormMount('block-1', 'sign-up')], $mounts);
    }

    public function testWithoutContentThereIsNothingToMount(): void
    {
        self::assertSame([], new HybridFormMountResolver()->resolve([
            'content' => null,
        ]));
    }
}
