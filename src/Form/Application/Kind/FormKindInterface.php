<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Kind;

/**
 * A kind of form, such as the bundle's own `form` or a shop's checkout: which field types the builder offers, which
 * steps every form of the kind keeps and where its forms are listed in the admin. Register it with `#[AsFormKind]`.
 *
 * @api
 */
interface FormKindInterface
{
    /**
     * Translation key (domain `admin`) of the kind's name.
     */
    public function label(): string;

    /**
     * The field type keys the builder offers for this kind; null offers every registered field type.
     *
     * @return list<string>|null
     */
    public function fieldTypes(): ?array;

    /**
     * Steps a new form of this kind starts with and that the editor cannot remove.
     *
     * @return list<RequiredStep>
     */
    public function requiredSteps(): array;

    /**
     * The admin menu item listing the forms of this kind; null keeps them out of the menu.
     */
    public function navigation(): ?FormKindNavigation;
}
