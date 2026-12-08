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
     * @deprecated since 0.6, every section shows open on the settings document (ADR 024); call technical() for a
     *             section meant for administrators. Does nothing; removed in 2.0.
     */
    public function collapsed(): self
    {
        trigger_deprecation('yiggle/hive-bundle', '0.6', '"%s::collapsed()" does nothing, every settings section shows open; call technical() for a section meant for administrators. It will be removed in 2.0.', self::class);

        return $this;
    }

    /**
     * @deprecated since 0.6, a section never collapses (ADR 024); removed in 2.0.
     */
    public function isCollapsed(): bool
    {
        return false;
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
