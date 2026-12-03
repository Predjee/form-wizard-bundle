<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Overview;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminQueryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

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
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'latestSubmissions';
    }

    /**
     * @return array{total: int, items: list<array{id: string, createdAt: string, status: string}>}|null
     */
    #[\Override]
    public function read(WizardFormInterface $form): ?array
    {
        if (! $this->securityChecker->hasPermission(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)) {
            return null;
        }

        $page = $this->submissions->findPageForForm($form->getUuid(), 1, self::LIMIT, null);

        return [
            'total' => $page['total'],
            'items' => array_map(static fn (WizardSubmissionInterface $submission): array => [
                'id' => $submission->getUuid(),
                'createdAt' => $submission->getCreatedAt()->format(\DATE_ATOM),
                'status' => $submission->getStatus()->value,
            ], $page['items']),
        ];
    }
}
