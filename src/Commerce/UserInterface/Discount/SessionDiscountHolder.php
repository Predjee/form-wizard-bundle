<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\UserInterface\Discount;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;
use Yiggle\FormWizardBundle\Commerce\Application\Discount\DiscountHolderInterface;

/**
 * A random id kept in the visitor's session; without a session (a console command) one id per process.
 *
 * @internal
 */
final class SessionDiscountHolder implements DiscountHolderInterface
{
    private const string KEY = 'yiggle_fw_discount_holder';

    private ?string $fallback = null;

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    #[\Override]
    public function id(): string
    {
        $session = $this->requestStack->getCurrentRequest()?->hasSession() === true ? $this->requestStack->getSession() : null;
        if ($session === null) {
            return $this->fallback ??= Uuid::v4()->toRfc4122();
        }

        $id = $session->get(self::KEY);
        if (! \is_string($id) || $id === '') {
            $id = Uuid::v4()->toRfc4122();
            $session->set(self::KEY, $id);
        }

        return $id;
    }
}
