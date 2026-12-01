<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeMergeInterface;

use function assert;

final readonly class Pattern implements ICUTypeInterface, ICUTypeMergeInterface
{
    public function __construct(public string $value)
    {
    }

    /**
     * An apostrophe is doubled only where ICU could read it as the start of quoted text:
     * before a syntax character or another apostrophe, and at the end, where the next
     * character is not known. "Don't" stays "Don't".
     */
    public function __toString(): string
    {
        return (string) preg_replace('/\'(?=[{}#|\']|\\z)/', '\'\'', $this->value);
    }

    public static function create(string $value, array $options = []): ICUTypeInterface
    {
        return new self($value);
    }

    public function getAllVariants(array $cases = []): array
    {
        return [new Variant(types: new Types([$this]))];
    }

    public function getAllVariables(): array
    {
        return [];
    }

    public function merge(ICUTypeInterface $next): array
    {
        assert($next instanceof self || $next instanceof Text);

        return [
            new self($this->value . $next->value),
        ];
    }
}
