<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Form\Flow;

use Symfony\Component\Form\Flow\DataStorage\DataStorageInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache\VisitorSession;

/**
 * @internal Session storage implementation used internally by the wizard runtime.
 */
final readonly class MergingSessionDataStorage implements DataStorageInterface
{
    public function __construct(
        private string $key,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * @param object|array<mixed> $data
     */
    #[\Override]
    public function save(object|array $data): void
    {
        $existing = $this->load();
        $postedSteps = $this->requestStack->getCurrentRequest()?->request->all('wizard_flow') ?? [];

        if (is_array($existing) && is_array($data)) {
            /** @var array<string|int, mixed> $merged */
            $merged = $existing;

            /** @var array<string|int, mixed> $data */
            foreach ($data as $key => $value) {
                if ($key === 'currentStep') {
                    $merged[$key] = $value;
                    continue;
                }

                if (! array_key_exists($key, $merged) || ! $this->isEmptyStepData($value) || array_key_exists($key, $postedSteps)) {
                    $merged[$key] = $value;
                }
            }
            $data = $merged;
        }

        $this->requestStack->getSession()->set($this->key, $data);
    }

    /**
     * @param object|array<mixed>|null $default
     * @return object|array<mixed>|null
     */
    #[\Override]
    public function load(object|array|null $default = null): object|array|null
    {
        if (! VisitorSession::exists($this->requestStack->getMainRequest())) {
            return $default;
        }

        /** @var object|array<mixed>|null $data */
        $data = $this->requestStack->getSession()->get($this->key, $default);

        return $data;
    }

    #[\Override]
    public function clear(): void
    {
        if (VisitorSession::exists($this->requestStack->getMainRequest())) {
            $this->requestStack->getSession()->remove($this->key);
        }
    }

    private function isEmptyStepData(mixed $value): bool
    {
        if (! is_array($value)) {
            return $value === null || $value === '';
        }

        if ($value === []) {
            return true;
        }
        return array_all($value, fn ($v): bool => ! ($v !== null && $v !== ''));
    }
}
