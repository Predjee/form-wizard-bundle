<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Symfony\Component\HttpFoundation\Request;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\FixedValueFieldTypeInterface;
use Yiggle\Hive\Form\Domain\FieldType\PrefillableFieldTypeInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Shared\Domain\Types;
use Yiggle\Hive\Submission\UserInterface\HttpCache\VisitorSession;

/**
 * Answers filled in from the page link (`?package=gold`). Values are validated by their field type when the
 * link is opened and kept in the session, so they survive the steps. Fixed-value (hidden) fields and locked
 * fields are enforced: the server sets their value and ignores whatever is posted.
 *
 * @internal
 *
 * @phpstan-import-type SubmittedData from Types
 */
final readonly class FlowPrefill
{
    public const string PARAM = 'prefillParam';

    public const string LOCKED = 'prefillLocked';

    public function __construct(
        private FieldTypeRegistryInterface $registry,
    ) {
    }

    public function capture(Request $request, FormInterface $form): void
    {
        if (! $request->isMethod('GET') || $request->query->count() === 0 || ! $request->hasSession()) {
            return;
        }

        $values = $this->fromSession($request, $form);
        foreach ($this->stepFields($form) as $stepUuid => $stepFields) {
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

        $request->getSession()->set($this->key($form), $values);
    }

    public function forget(Request $request, FormInterface $form): void
    {
        if (VisitorSession::exists($request)) {
            $request->getSession()->remove($this->key($form));
        }
    }

    /**
     * Values from the link that the visitor may still change.
     *
     * @return SubmittedData
     */
    public function suggested(Request $request, FormInterface $form): array
    {
        return $this->fromSession($request, $form);
    }

    /**
     * Values the server sets regardless of the POST: hidden fields and fields locked to their link value.
     *
     * @return SubmittedData
     */
    public function enforced(Request $request, FormInterface $form): array
    {
        $prefilled = $this->fromSession($request, $form);
        $enforced = [];

        foreach ($this->stepFields($form) as $stepUuid => $stepFields) {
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
    private function fromSession(Request $request, FormInterface $form): array
    {
        if (! VisitorSession::exists($request)) {
            return [];
        }

        $values = $request->getSession()->get($this->key($form), []);

        return \is_array($values) ? $values : [];
    }

    /**
     * @return array<string, list<StepField>>
     */
    private function stepFields(FormInterface $form): array
    {
        $fields = [];
        foreach ($form->getSteps() as $step) {
            $fields[$step->getUuid()] = array_values($step->getStepFields());
        }

        return $fields;
    }

    private function key(FormInterface $form): string
    {
        return 'hive_prefill_' . $form->getUuid();
    }
}
