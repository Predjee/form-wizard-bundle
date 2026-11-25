<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Model;

/**
 * File kinds an editor can allow; the content of each upload must match one of the MIME types.
 *
 * @internal
 */
enum FileKind: string
{
    case Images = 'images';
    case Pdf = 'pdf';
    case Office = 'office';

    /**
     * @return list<string>
     */
    public function mimeTypes(): array
    {
        return match ($this) {
            self::Images => ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif'],
            self::Pdf => ['application/pdf'],
            self::Office => [
                'application/msword',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.oasis.opendocument.text',
                'application/vnd.oasis.opendocument.spreadsheet',
            ],
        };
    }

    /**
     * Older content sniffers report Office files by their container format, so these are accepted
     * only together with a matching extension.
     *
     * @return array<string, list<string>> container MIME type => extensions
     */
    public function containerTypes(): array
    {
        return match ($this) {
            self::Office => [
                'application/zip' => ['docx', 'xlsx', 'odt', 'ods'],
                'application/cdfv2' => ['doc', 'xls'],
                'application/x-ole-storage' => ['doc', 'xls'],
            ],
            default => [],
        };
    }

    /**
     * @param list<self> $kinds
     */
    public static function accepts(array $kinds, string $mimeType, string $extension): bool
    {
        $mimeType = strtolower($mimeType);
        $extension = strtolower($extension);
        return array_any($kinds, fn (\Yiggle\FormWizardBundle\Form\Domain\Model\FileKind $kind): bool => \in_array($mimeType, $kind->mimeTypes(), true) || \in_array($extension, $kind->containerTypes()[$mimeType] ?? [], true));
    }

    /**
     * @param mixed $values stored editor choice
     * @return list<self>
     */
    public static function listFrom(mixed $values): array
    {
        $kinds = array_values(array_filter(array_map(
            static fn (mixed $value): ?self => \is_string($value) ? self::tryFrom($value) : null,
            \is_array($values) ? $values : [],
        )));

        return $kinds === [] ? self::cases() : $kinds;
    }

    /**
     * Value for the HTML accept attribute, so the browser offers matching files first.
     *
     * @param list<self> $kinds
     */
    public static function acceptAttribute(array $kinds): string
    {
        $extensions = [
            self::Images->value => '.jpg,.jpeg,.png,.gif,.webp,.heic',
            self::Pdf->value => '.pdf',
            self::Office->value => '.doc,.docx,.xls,.xlsx,.odt,.ods',
        ];

        return implode(',', array_map(static fn (self $kind): string => $extensions[$kind->value], $kinds));
    }
}
