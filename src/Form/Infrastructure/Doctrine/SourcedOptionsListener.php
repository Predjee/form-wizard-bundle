<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostLoadEventArgs;
use Doctrine\ORM\Events;
use Yiggle\FormWizardBundle\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;

/**
 * Gives a loaded field with an option source that source's options, so every reader of the field's configuration
 * sees them without knowing about sources.
 *
 * @internal
 */
#[AsDoctrineListener(event: Events::postLoad)]
final readonly class SourcedOptionsListener
{
    public function __construct(
        private OptionSourceRegistry $sources,
    ) {
    }

    public function postLoad(PostLoadEventArgs $args): void
    {
        $field = $args->getObject();
        if ($field instanceof WizardField) {
            $this->sources->applyTo($field);
        }
    }
}
