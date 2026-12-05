<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Kind;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Form kinds by key. The bundle's own kind is always there, also when its service is not registered.
 *
 * @internal
 */
final readonly class FormKindRegistry
{
    /**
     * @param ServiceProviderInterface<FormKindInterface> $kinds
     */
    public function __construct(
        #[AutowireLocator(AsFormKind::TAG, indexAttribute: 'key')]
        private ServiceProviderInterface $kinds = new ServiceLocator([]),
    ) {
    }

    public function has(string $key): bool
    {
        return $key === DefaultFormKind::KEY || $this->kinds->has($key);
    }

    /**
     * @throws UnknownFormKind
     */
    public function get(string $key): FormKindInterface
    {
        if ($this->kinds->has($key)) {
            return $this->kinds->get($key);
        }

        return $key === DefaultFormKind::KEY ? new DefaultFormKind() : throw new UnknownFormKind($key);
    }

    /**
     * The kind of a form, or null when the package that registered it is no longer installed.
     */
    public function of(WizardFormInterface $form): ?FormKindInterface
    {
        return $this->has($form->getKind()) ? $this->get($form->getKind()) : null;
    }

    /**
     * @return array<string, FormKindInterface>
     */
    public function all(): array
    {
        $kinds = [
            DefaultFormKind::KEY => $this->get(DefaultFormKind::KEY),
        ];
        foreach (array_keys($this->kinds->getProvidedServices()) as $key) {
            $kinds[$key] = $this->kinds->get($key);
        }

        return $kinds;
    }

    /**
     * Whether forms of a kind may use a field type. A form of an unknown kind keeps every type it has.
     */
    public function allowsFieldType(WizardFormInterface $form, string $type): bool
    {
        $types = $this->of($form)?->fieldTypes();

        return $types === null || \in_array($type, $types, true);
    }
}
