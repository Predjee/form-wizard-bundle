<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

/**
 * Collects the title, help line and fields of one settings section (ADR 016). Only the bundle turns this into
 * Sulu metadata, so sections do not depend on Sulu's metadata API.
 *
 * @api
 */
final class SettingsSectionBuilder extends SettingsFields
{
    private ?string $title = null;

    private ?string $help = null;

    private int $colspan = 12;

    private bool $collapsed = false;

    private bool $technical = false;

    public function __construct(
        private readonly string $name,
    ) {
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * One line under the title that says what the section is for (ADR 015).
     */
    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    /**
     * The width on Sulu's 12-column grid; two short sections of 6 share a row (ADR 017).
     */
    public function colspan(int $colspan): self
    {
        if ($colspan < 1 || $colspan > 12) {
            throw new \InvalidArgumentException(\sprintf('The colspan of section "%s" must be between 1 and 12.', $this->name));
        }

        $this->colspan = $colspan;

        return $this;
    }

    /**
     * Closed until the editor opens it; shows the section's summary (FormSettingsSummaryInterface) meanwhile.
     * For sections that are rarely changed (ADR 017). In an AdminFormInterface form, the resource sends the summary
     * under `_summaries`, keyed by section name.
     */
    public function collapsed(): self
    {
        $this->collapsed = true;

        return $this;
    }

    public function isCollapsed(): bool
    {
        return $this->collapsed;
    }

    /**
     * Rarely changed and meant for administrators, such as connections to other systems (ADR 024): listed apart in
     * the settings index and drawn quieter.
     */
    public function technical(): self
    {
        $this->technical = true;

        return $this;
    }

    public function isTechnical(): bool
    {
        return $this->technical;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function titleKey(): ?string
    {
        return $this->title;
    }

    public function helpKey(): ?string
    {
        return $this->help;
    }

    public function width(): int
    {
        return $this->colspan;
    }
}
