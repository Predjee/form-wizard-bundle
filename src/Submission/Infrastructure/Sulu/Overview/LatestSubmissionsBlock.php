<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Overview;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListColumns;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The newest submissions, only for who may see submissions. Date and status only, never answers.
 *
 * @internal
 */
final readonly class LatestSubmissionsBlock implements FormOverviewBlockInterface
{
    private const int LIMIT = 5;

    public function __construct(
        private SubmissionAdminQueryInterface $submissions,
        private SecurityCheckerInterface $securityChecker,
        private SubmissionListColumns $columns,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'latestSubmissions';
    }

    /**
     * @return array{total: int, items: list<array{id: string, createdAt: string, status: string, person: ?string}>}|null
     */
    #[\Override]
    public function read(WizardFormInterface $form): ?array
    {
        if (! $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return null;
        }

        $page = $this->submissions->findPageForForm($form->getUuid(), 1, self::LIMIT, null);
        $columns = $this->columns->for($page['items'], $form->getLocale() ?? 'en');

        return [
            'total' => $page['total'],
            'items' => array_map(static fn (WizardSubmissionInterface $submission): array => [
                'id' => $submission->getUuid(),
                'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
                'status' => $submission->getStatus()->value,
                'person' => self::person($columns[$submission->getUuid()] ?? []),
            ], $page['items']),
        ];
    }

    /**
     * @param array<string, scalar|null> $columns
     */
    private static function person(array $columns): ?string
    {
        foreach (['name', 'email'] as $key) {
            if (\is_string($columns[$key] ?? null) && $columns[$key] !== '') {
                return $columns[$key];
            }
        }

        return null;
    }
}
