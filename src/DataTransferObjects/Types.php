<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeMergeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeVariableInterface;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use Stringable;

use const PREG_SPLIT_DELIM_CAPTURE;
use const PREG_SPLIT_NO_EMPTY;

final readonly class Types implements Stringable
{
    /**
     * @param ICUTypeInterface[] $types
     */
    public function __construct(public array $types = [])
    {
    }

    public function __toString(): string
    {
        return implode('', $this->types);
    }

    /**
     * Splits text into pieces where every "#" is a piece of its own.
     *
     * @return list<string>
     */
    public static function splitHash(string $text): array
    {
        $pieces = preg_split('/(#)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY);

        return $pieces === false ? [$text] : $pieces;
    }

    /**
     * Builds Types from untrusted input (e.g. options passed to create()).
     *
     * @param array<mixed> $items
     *
     * @throws InvalidMessageException
     */
    public static function fromList(array $items, string $context): self
    {
        $types = [];

        foreach ($items as $item) {
            if (!$item instanceof ICUTypeInterface) {
                throw InvalidMessageException::invalidOption($context);
            }

            $types[] = $item;
        }

        return new self($types);
    }

    /**
     * @param array<string, array<string, string|string[]|null>> $cases
     *
     * @return Variant[]
     */
    public function getAllVariants(array $cases = []): array
    {
        $typeVariants = [];

        foreach ($this->types as $type) {
            $typeVariants[] = $type->getAllVariants($cases);
        }

        $result = [new Variant(cases: $cases)];

        foreach ($typeVariants as $variants) {
            $temp = [];

            foreach ($result as $product) {
                foreach ($variants as $variant) {
                    $value = $product->merge($variant);

                    if ($value !== null) {
                        $temp[] = $value;
                    }
                }
            }

            $result = $temp;
        }

        return $result;
    }

    /**
     * @return string[]
     */
    public function getAllVariables(): array
    {
        $result = [];

        foreach ($this->types as $type) {
            $result[] = $type->getAllVariables();
        }

        return array_values(array_unique(array_merge([], ...$result)));
    }

    /**
     * @param callable(ICUTypeInterface): ICUTypeInterface $callback
     */
    public function map(callable $callback): self
    {
        return new self(array_map($callback, $this->types));
    }

    /**
     * @param callable(ICUTypeInterface): bool $callback
     */
    public function filter(callable $callback): self
    {
        return new self(array_values(array_filter($this->types, $callback)));
    }

    public function quote(): self
    {
        return $this->map(static fn (ICUTypeInterface $type) => $type instanceof Pattern ? $type : new Text((string) $type));
    }

    public function replaceVariableName(string $from, string $to): self
    {
        return $this->map(
            static fn (ICUTypeInterface $type) => $type instanceof Variable && $type->value === $from
                ? new Variable($to)
                : $type,
        );
    }

    /**
     * @param array<string, string> $values
     */
    public function setValues(array $values): self
    {
        return $this->map(
            static fn (ICUTypeInterface $type) => $type instanceof ICUTypeVariableInterface && isset($values[$type->getValue()])
                ? new Text($values[$type->getValue()])
                : $type,
        );
    }

    public function getVariables(): self
    {
        return $this->filter(static fn (ICUTypeInterface $type) => $type instanceof ICUTypeVariableInterface);
    }

    /**
     * Replaces leaf patterns whose value is a key of $replace with the given types.
     *
     * @param array<array-key, Types> $replace
     */
    public function replaceRecursive(array $replace): self
    {
        $result = [];

        foreach ($this->types as $type) {
            if ($type instanceof Pattern && isset($replace[$type->value])) {
                foreach ($replace[$type->value]->types as $item) {
                    $result[] = $item;
                }

                continue;
            }

            if ($type instanceof AbstractSelect) {
                $result[] = $type->replaceRecursive($replace);

                continue;
            }

            $result[] = $type;
        }

        return new self($result);
    }

    public function isEmpty(): bool
    {
        return $this->types === [];
    }

    /**
     * Applies $callback to every element, descending into select/plural options.
     *
     * @param callable(ICUTypeInterface): ICUTypeInterface $callback
     */
    public function mapDeep(callable $callback): self
    {
        return $this->map(static fn (ICUTypeInterface $type): ICUTypeInterface => $callback(
            $type instanceof AbstractSelect
                ? $type->mapOptions(static fn (Types $types): Types => $types->mapDeep($callback))
                : $type,
        ));
    }

    /**
     * Merges adjacent literal elements of the same kind (Pattern+Pattern, Text+Text).
     */
    public function normalize(): self
    {
        $result = [];

        foreach ($this->types as $type) {
            $last = $result === [] ? null : $result[array_key_last($result)];

            if ($last instanceof ICUTypeMergeInterface && $type::class === $last::class) {
                array_pop($result);
                array_push($result, ...$last->merge($type));

                continue;
            }

            $result[] = $type;
        }

        return new self($result);
    }

    /**
     * Turns the top-level `#` (and unquoted `#` in patterns) into the plural variable.
     */
    public function bindHash(string $variable): self
    {
        $result = [];

        foreach ($this->types as $type) {
            if ($type instanceof Variable && $type->value === '#') {
                $result[] = new Variable($variable);
            } elseif ($type instanceof Pattern && str_contains($type->value, '#')) {
                foreach (self::splitHash($type->value) as $piece) {
                    $result[] = $piece === '#' ? new Variable($variable) : new Pattern($piece);
                }
            } else {
                $result[] = $type;
            }
        }

        return new self($result);
    }

    /**
     * Turns top-level `#` variables into literal text.
     */
    public function literalHash(): self
    {
        return $this->map(
            static fn (ICUTypeInterface $type): ICUTypeInterface => $type instanceof Variable && $type->value === '#'
                ? new Pattern('#')
                : $type,
        )->normalize();
    }

    /**
     * All select/plural/selectordinal arguments of the tree keyed by their dimension.
     * The first occurrence wins.
     *
     * @return array<string, AbstractSelect>
     */
    public function getSelectors(): array
    {
        $result = [];

        foreach ($this->types as $type) {
            if ($type instanceof AbstractSelect) {
                $result[$type->getDimension()] ??= $type;

                foreach ($type->getOptions() as $option) {
                    $result += $option->getSelectors();
                }
            }
        }

        return $result;
    }

    /**
     * php-intl rejects a plain `{n}` when `n` is also a plural/selectordinal argument
     * (U_ARGUMENT_TYPE_MISMATCH). Such references outside the `#` position are
     * rewritten to `{n, number}`.
     */
    public function withNumericPluralArguments(): self
    {
        $names = [];

        foreach ($this->getSelectors() as $selector) {
            if ($selector instanceof AbstractPluralSelect) {
                $names[$selector->value] = true;
            }
        }

        return $names === [] ? $this : $this->numerify($names, null);
    }

    /**
     * @param array<string, true> $names
     */
    private function numerify(array $names, string|null $hashOwner): self
    {
        $result = [];

        foreach ($this->types as $type) {
            if ($type instanceof Variable && isset($names[$type->value]) && $type->value !== $hashOwner) {
                $result[] = Number::create($type->value);
            } elseif ($type instanceof AbstractSelect) {
                $owner = $type instanceof AbstractPluralSelect ? $type->value : null;
                $result[] = $type->mapOptions(static fn (Types $types): Types => $types->numerify($names, $owner));
            } else {
                $result[] = $type;
            }
        }

        return new self($result);
    }
}
