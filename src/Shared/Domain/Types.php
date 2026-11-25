<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Domain;

/**
 * @internal Shared array shapes, imported with `@phpstan-import-type`. This class must stay autoloadable: Symfony
 * TypeInfo (serializer, property info) resolves imported type aliases at runtime by loading the class they come from.
 *
 * @phpstan-type StepUuid string
 * @phpstan-type FieldName string
 * @phpstan-type SubmittedData array<StepUuid, array<FieldName, mixed>>
 *
 * @phpstan-type Config array<string, mixed>
 */
final class Types
{
}
