<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * @internal
 */
final readonly class WizardReceiverInput
{
    public function __construct(
        public ?string $id = null,
        public string $type = 'receiver',
        public string $receiverType = 'to',
        #[Assert\NotBlank, Assert\Email]
        public string $email = '',
        public ?string $name = null,
        /**
         * @var array<string, mixed>|null
         */
        public ?array $conditions = null,
    ) {
    }
}
