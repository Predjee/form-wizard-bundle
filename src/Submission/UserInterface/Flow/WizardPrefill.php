<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Flow;

use Symfony\Component\HttpFoundation\Request;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\FixedValueFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Shared\Domain\Types;
use Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache\VisitorSession;

/**
 * Answers filled in from the page link (`?package=gold`). Values are validated by their field type when the
 * link is opened and kept in the session, so they survive the steps. Fixed-value (hidden) fields and locked
 * fields are enforced: the server sets their value and ignores whatever is posted.
 *
 * @internal
 *
 * @phpstan-import-type SubmittedData from Types
 */
final readonly class WizardPrefill
{
    public const string PARAM = 'prefillParam';

    public const string LOCKED = 'prefillLocked';

    public function __construct(
        private WizardFieldTypeRegistryInterface $registry,
    ) {
    }

    public function capture(Request $request, WizardFormInterface $wizard): void
    {
        if (! $request->isMethod('GET') || $request->query->count() === 0 || ! $request->hasSession()) {
            return;
        }

        $values = $this->fromSession($request, $wizard);
        foreach ($this->stepFields($wizard) as $stepUuid => $stepFields) {
            foreach ($stepFields as $stepField) {
                $field = $stepField->getField();
                $param = $this->param($field->getConfig());
                $raw = $param !== null ? $request->query->all()[$param] ?? null : null;
                if (! \is_string($raw)) {
                    continue;
                }

                $handler = $this->registry->has($field->getType()) ? $this->registry->get($field->getType()) : null;
                $value = $handler instanceof PrefillableFieldTypeInterface ? $handler->prefillValue($field->getConfig(), $raw) : null;
                if ($value !== null) {
                    $values[$stepUuid][$field->getName()] = $value;
                }
            }
        }

        $request->getSession()->set($this->key($wizard), $values);
    }

    public function forget(Request $request, WizardFormInterface $wizard): void
    {
        if (VisitorSession::exists($request)) {
            $request->getSession()->remove($this->key($wizard));
        }
    }

    /**
     * Values from the link that the visitor may still change.
     *
     * @return SubmittedData
     */
    public function suggested(Request $request, WizardFormInterface $wizard): array
    {
        return $this->fromSession($request, $wizard);
    }

    /**
     * Values the server sets regardless of the POST: hidden fields and fields locked to their link value.
     *
     * @return SubmittedData
     */
    public function enforced(Request $request, WizardFormInterface $wizard): array
    {
        $prefilled = $this->fromSession($request, $wizard);
        $enforced = [];

        foreach ($this->stepFields($wizard) as $stepUuid => $stepFields) {
            foreach ($stepFields as $stepField) {
                $field = $stepField->getField();
                $name = $field->getName();
                $config = $field->getConfig();
                $fromLink = $prefilled[$stepUuid][$name] ?? null;

                $handler = $this->registry->has($field->getType()) ? $this->registry->get($field->getType()) : null;
                if ($handler instanceof FixedValueFieldTypeInterface) {
                    $enforced[$stepUuid][$name] = $fromLink ?? $handler->fixedValue($config);
                } elseif ($fromLink !== null && ($config[self::LOCKED] ?? false) === true) {
                    $enforced[$stepUuid][$name] = $fromLink;
                }
            }
        }

        return $enforced;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function param(array $config): ?string
    {
        $param = $config[self::PARAM] ?? null;

        return \is_string($param) && trim($param) !== '' ? trim($param) : null;
    }

    /**
     * @return SubmittedData
     */
    private function fromSession(Request $request, WizardFormInterface $wizard): array
    {
        if (! VisitorSession::exists($request)) {
            return [];
        }

        $values = $request->getSession()->get($this->key($wizard), []);

        return \is_array($values) ? $values : [];
    }

    /**
     * @return array<string, list<WizardStepField>>
     */
    private function stepFields(WizardFormInterface $wizard): array
    {
        $fields = [];
        foreach ($wizard->getSteps() as $step) {
            $fields[$step->getUuid()] = array_values($step->getStepFields());
        }

        return $fields;
    }

    private function key(WizardFormInterface $wizard): string
    {
        return 'fw_prefill_' . $wizard->getUuid();
    }
}
