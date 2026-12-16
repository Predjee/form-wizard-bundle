<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Preview;

/**
 * @internal
 */
final readonly class PreviewPage
{
    public function __construct(
        public string $template,
        /**
         * @var array<string, mixed>
         */
        public array $requestAttributes,
    ) {
    }
}
