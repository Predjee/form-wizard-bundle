<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\OptionSource;

/**
 * Options a choice-with-price field takes from outside the form, such as a catalogue: value, label, price, tax
 * category and the item they reserve. Register it with `#[AsOptionSource]`. The bundle checks every option before
 * use and never stores them; the editor sees them read-only.
 *
 * @api
 */
interface OptionSourceInterface
{
    /**
     * Translation key (domain `admin`) of the name the editor picks the source by.
     */
    public function label(): string;

    /**
     * The options in the order offered. Called at most once per request.
     *
     * @return list<SourceOption>
     */
    public function options(): array;
}
