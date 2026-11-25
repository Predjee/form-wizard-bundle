<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Type;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
final class LifecycleMailTypeRegistry
{
    /**
     * @var array<string, LifecycleMailTypeInterface>|null
     */
    private ?array $types = null;

    /**
     * @var array<string, LifecycleMailTypeProviderInterface>
     */
    private array $owners = [];

    /**
     * @param iterable<LifecycleMailTypeProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(LifecycleMailTypeProviderInterface::TAG)]
        private readonly iterable $providers = [],
    ) {
    }

    public function get(string $key): ?LifecycleMailTypeInterface
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @return array<string, LifecycleMailTypeInterface>
     */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $types = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->mailTypes() as $type) {
                if (isset($types[$type->key()])) {
                    throw new \LogicException(sprintf('Lifecycle mail type "%s" is registered twice.', $type->key()));
                }
                $types[$type->key()] = $type;
                $this->owners[$type->key()] = $provider;
            }
        }

        return $this->types = $types;
    }

    /**
     * Asks the provider that registered the type; an unregistered type never applies.
     */
    public function appliesToSubmission(LifecycleMailTypeInterface $type, WizardSubmissionInterface $submission): bool
    {
        $this->all();
        $owner = $this->owners[$type->key()] ?? null;

        return $owner !== null && $owner->appliesToSubmission($type, $submission);
    }
}
