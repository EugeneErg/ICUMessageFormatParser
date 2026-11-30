<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

final readonly class SelectOrdinal extends AbstractPluralSelect
{
    public static function getName(): string
    {
        return 'selectordinal';
    }

    protected static function instantiate(
        string $value,
        Types $other,
        Types|null $zero,
        Types|null $one,
        Types|null $two,
        Types|null $few,
        Types|null $many,
        array $numbers,
        int $offset,
    ): static {
        return new self($value, $other, $zero, $one, $two, $few, $many, $numbers, $offset);
    }
}
