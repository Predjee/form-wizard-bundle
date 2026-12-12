<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\FieldValue;

/**
 * A date answer as stored: "Y-m-d". Submissions stored before 0.6 hold the JSON form of a PHP DateTime instead
 * ({"date": "1990-05-17 00:00:00.000000", "timezone_type": 3, "timezone": "UTC"}), which is read as well.
 *
 * @internal
 */
final class DateAnswer
{
    private const string FORMAT = 'Y-m-d';

    public static function fromStored(mixed $value): ?\DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)->setTime(0, 0);
        }
        if (\is_array($value) && \is_string($value['date'] ?? null) && \array_key_exists('timezone_type', $value)) {
            $value = substr($value['date'], 0, 10);
        }
        if (! \is_string($value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!' . self::FORMAT, $value);

        return $date !== false && $date->format(self::FORMAT) === $value ? $date : null;
    }

    /**
     * The submitted answers with every date, also inside repeatable groups, as "Y-m-d".
     *
     * @param array<array-key, mixed> $answers
     * @return array<array-key, mixed>
     */
    public static function storable(array $answers): array
    {
        return array_map(
            static fn (mixed $value): mixed => match (true) {
                $value instanceof \DateTimeInterface => $value->format(self::FORMAT),
                \is_array($value) => self::storable($value),
                default => $value,
            },
            $answers,
        );
    }
}
