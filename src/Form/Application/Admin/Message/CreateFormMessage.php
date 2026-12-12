<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Message;

use Yiggle\Hive\Form\Application\Admin\FormAggregateInput;
use Yiggle\Hive\Form\Application\Kind\DefaultFormKind;

/**
 * Creates a form from the admin editor. Handled on `sulu_message_bus`; the handler returns the new form.
 *
 * @internal
 */
final readonly class CreateFormMessage
{
    /**
     * @param array<string, mixed> $payload the raw request, for the admin sections of other contexts
     */
    public function __construct(
        public FormAggregateInput $input,
        public array $payload = [],
        public string $kind = DefaultFormKind::KEY,
    ) {
    }
}
