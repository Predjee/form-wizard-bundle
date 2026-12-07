<?php

declare(strict_types=1);

namespace Yiggle\Hive\Upload\Infrastructure\Sulu;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;

/**
 * @internal
 */
final readonly class SuluFileDownloadUrlGenerator implements FileDownloadUrlGeneratorInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function generate(string $submissionUuid, string $fileId, ?string $origin = null): string
    {
        $parameters = [
            'submission' => $submissionUuid,
            'file' => $fileId,
        ];

        if ($origin !== null) {
            return $origin . $this->urlGenerator->generate('hive_admin_submission_file', $parameters);
        }

        return $this->urlGenerator->generate('hive_admin_submission_file', $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
