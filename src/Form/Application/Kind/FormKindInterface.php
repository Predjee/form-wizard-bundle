<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Kind;

/**
 * Such as the bundle's own `form` or a shop's checkout. Register it with `#[AsFormKind]`.
 *
 * @api
 */
interface FormKindInterface
{
    /**
     * Translation key (domain `admin`).
     */
    public function label(): string;

    /**
     * Null offers every registered field type.
     *
     * @return list<string>|null
     */
    public function fieldTypes(): ?array;

    /**
     * The editor cannot remove them.
     *
     * @return list<RequiredStep>
     */
    public function requiredSteps(): array;

    /**
     * Null keeps them out of the menu.
     */
    public function navigation(): ?FormKindNavigation;
}
