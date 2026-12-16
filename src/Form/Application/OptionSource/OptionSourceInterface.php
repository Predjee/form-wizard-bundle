<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\OptionSource;

/**
 * Such as a catalogue. The bundle checks every option before use and never stores them; the editor sees them read-only.
 *
 * @api
 */
interface OptionSourceInterface
{
    /**
     * Translation key (domain `admin`).
     */
    public function label(): string;

    /**
     * In the order offered. Called at most once per request.
     *
     * @return list<SourceOption>
     */
    public function options(): array;
}
