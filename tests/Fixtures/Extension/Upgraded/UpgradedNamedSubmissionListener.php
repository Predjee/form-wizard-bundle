<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension\Upgraded;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Event\WizardSubmissionCreatedEvent;

/**
 * A host listener written against the names from before the rename: the event it listens to and the service it is
 * autowired with.
 */
final class UpgradedNamedSubmissionListener
{
    /**
     * @var list<string> titles of the forms of the submissions it saw
     */
    public array $formTitles = [];

    public function __construct(
        private readonly WizardFormRepositoryInterface $forms,
    ) {
    }

    #[AsEventListener]
    public function __invoke(WizardSubmissionCreatedEvent $event): void
    {
        $this->formTitles[] = (string) $this->forms->findByUuid($event->form->getUuid())?->getTitle();
    }
}
