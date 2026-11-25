<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\Domain\Model;

/**
 * What a submission stores for an uploaded file; the file itself lives in the upload storage.
 *
 * @internal
 */
final readonly class FileReference
{
    public const string ID_PATTERN = '/^[a-f0-9]{32}$/D';

    public function __construct(
        public string $id,
        public string $name,
        public int $size,
        public string $mimeType,
    ) {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new \InvalidArgumentException('Invalid file id.');
        }
    }

    public static function create(string $name, int $size, string $mimeType): self
    {
        return new self(bin2hex(random_bytes(16)), self::safeName($name), $size, $mimeType);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        try {
            return new self((string) ($data['id'] ?? ''), (string) ($data['name'] ?? ''), (int) ($data['size'] ?? 0), (string) ($data['mimeType'] ?? ''));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return list<self>
     */
    public static function listFrom(mixed $value): array
    {
        if (! \is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $entry): ?self => \is_array($entry) ? self::fromArray($entry) : null,
            $value,
        )));
    }

    public static function isList(mixed $value): bool
    {
        return \is_array($value) && $value !== [] && array_is_list($value)
            && \count(self::listFrom($value)) === \count($value);
    }

    /**
     * @return array{id: string, name: string, size: int, mimeType: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'size' => $this->size,
            'mimeType' => $this->mimeType,
        ];
    }

    private static function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F"<>:|?*]+/u', '', $name) ?? '';
        $name = trim(mb_substr($name, -150));

        return $name === '' ? 'file' : $name;
    }
}
