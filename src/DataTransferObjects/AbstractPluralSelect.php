<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

use function count;
use function in_array;
use function is_array;
use function is_int;

/**
 * Shared behaviour of `plural` and `selectordinal`.
 *
 * `#` handling follows ICU4C (php-intl): it is the formatted number only at the
 * top level of a sub-message; inside nested arguments it is a literal character.
 */
abstract readonly class AbstractPluralSelect extends AbstractSelect
{
    public const CATEGORIES = ['zero', 'one', 'two', 'few', 'many'];

    /**
     * @param array<array-key, Types> $numbers exact-match cases keyed by number (without "=")
     * @param int $offset subtracted from the value before the category is chosen; `#` shows value − offset
     */
    final public function __construct(
        string $value,
        public Types $other,
        public Types|null $zero = null,
        public Types|null $one = null,
        public Types|null $two = null,
        public Types|null $few = null,
        public Types|null $many = null,
        public array $numbers = [],
        public int $offset = 0,
    ) {
        parent::__construct($value);
    }

    public function __toString(): string
    {
        $options = [];

        foreach ($this->getOptions() as $key => $value) {
            $options[] = $key . ' {' . $this->renderOption($value) . '}';
        }

        $offset = $this->offset !== 0 ? ' offset:' . $this->offset : '';

        return '{' . $this->value . ', ' . static::getName() . ',' . $offset . ' ' . implode(' ', $options) . '}';
    }

    /**
     * Unquoted `#` (a `#` variable or a `#` inside a Pattern) at the top level of
     * an option is the argument's number. A missing `other` becomes empty.
     *
     * @param array<mixed> $options
     */
    public static function create(string $value, array $options = []): static
    {
        $offset = 0;
        $types = [];

        foreach ($options as $key => $option) {
            $key = (string) $key;

            if ($key === 'offset' && is_int($option)) {
                $offset = $option;

                continue;
            }

            if (!is_array($option)) {
                throw InvalidMessageException::invalidOption($key);
            }

            $types[$key] = Types::fromList($option, $key)->bindHash($value);
        }

        // kept for backward compatibility: a missing `other` becomes an empty message
        $types[self::OTHER] ??= new Types();

        return static::fromOptions($value, $types, $offset);
    }

    /**
     * @param array<array-key, Types> $options
     */
    protected static function fromOptions(string $value, array $options, int $offset): static
    {
        if (!isset($options[self::OTHER])) {
            throw InvalidMessageException::missingOther(static::getName(), $value);
        }

        $categories = [];
        $numbers = [];

        foreach ($options as $key => $option) {
            $key = (string) $key;

            if ($key === self::OTHER) {
                continue;
            }

            if (in_array($key, self::CATEGORIES, true)) {
                $categories[$key] = $option;
            } elseif (preg_match('/\\A=\\d+\\z/', $key) === 1) {
                $numbers[substr($key, 1)] = $option;
            } else {
                throw InvalidMessageException::invalidOption($key);
            }
        }

        return static::instantiate(
            value: $value,
            other: $options[self::OTHER],
            zero: $categories['zero'] ?? null,
            one: $categories['one'] ?? null,
            two: $categories['two'] ?? null,
            few: $categories['few'] ?? null,
            many: $categories['many'] ?? null,
            numbers: $numbers,
            offset: $offset,
        );
    }

    public function withOptions(array $options): static
    {
        return static::fromOptions($this->value, $options, $this->offset);
    }

    public function getOptions(): array
    {
        $result = [];

        // Numeric exact-match cases (=N) come first per ICU serialization convention
        foreach ($this->numbers as $key => $value) {
            $result['=' . $key] = $value;
        }

        foreach (self::CATEGORIES as $category) {
            if ($this->{$category} instanceof Types) {
                $result[$category] = $this->{$category};
            }
        }

        $result[self::OTHER] = $this->other;

        return $result;
    }

    /**
     * `#` is the number formatted for the locale (value − offset). A plain `{n}` would
     * show the raw value ("1000", "1.5"), so flat variants keep it as `{n, number}`
     * and, with an offset, as `{n, plural, offset:N other {#}}` (valid ICU on its own).
     * Both are turned back into `#` when the plural is rebuilt.
     */
    public function getAllVariants(array $cases = []): array
    {
        if ($this->isOffsetNumberOf($this)) {
            return [new Variant(new Types([$this]))]; // the stand-in itself is an atomic number
        }

        $number = $this->offset === 0 ? Number::create($this->value) : $this->offsetNumber();
        $options = array_map(
            fn (Types $option): Types => $option->map(
                fn (ICUTypeInterface $type): ICUTypeInterface => $type instanceof Variable && $type->value === $this->value ? $number : $type,
            ),
            $this->getOptions(),
        );

        return $this->variantsOf($options, $cases);
    }

    /**
     * True for an element that stands for `#` of this plural in flat variants:
     * the variable itself, `{n, number}` (no offset) or `{n, plural, offset:N other {#}}`.
     */
    public function isHash(ICUTypeInterface $type): bool
    {
        return ($type instanceof Variable && $type->value === $this->value)
            || ($this->offset === 0 && $type instanceof Number && $type->value === $this->value && $type->isPlain())
            || ($type instanceof self && $type->isOffsetNumberOf($this));
    }

    /**
     * True for the `{n, plural, offset:N other {#}}` stand-in of `#` produced by getAllVariants().
     */
    public function isOffsetNumberOf(self $plural): bool
    {
        return $this instanceof $plural
            && $this->value === $plural->value
            && $this->offset === $plural->offset
            && $this->offset !== 0
            && $this->numbers === []
            && array_keys($this->getOptions()) === [self::OTHER]
            && count($this->other->types) === 1
            && $this->other->types[0] instanceof Variable
            && $this->other->types[0]->value === $this->value;
    }

    private function offsetNumber(): static
    {
        return static::instantiate($this->value, new Types([new Variable($this->value)]), null, null, null, null, null, [], $this->offset);
    }

    private function renderOption(Types $option): Types
    {
        $result = [];

        foreach ($option->types as $type) {
            if ($this->isHash($type)) {
                $result[] = new Variable('#');
            } elseif ($type instanceof Pattern && str_contains($type->value, '#')) {
                // literal "#" that ended up here (e.g. moved by a rebuild) must be quoted
                foreach (Types::splitHash($type->value) as $piece) {
                    $result[] = $piece === '#' ? new Text('#') : new Pattern($piece);
                }
            } elseif ($type instanceof AbstractSelect) {
                // deeper `#` is literal, so the number has to be referenced explicitly
                $result[] = $type->mapOptions(fn (Types $types): Types => $types->mapDeep(
                    fn (ICUTypeInterface $t): ICUTypeInterface => $t instanceof Variable && $t->value === $this->value
                        ? Number::create($this->value)
                        : $t,
                ));
            } else {
                $result[] = $type;
            }
        }

        return new Types($result);
    }

    /**
     * @param array<array-key, Types> $numbers
     */
    abstract protected static function instantiate(
        string $value,
        Types $other,
        Types|null $zero,
        Types|null $one,
        Types|null $two,
        Types|null $few,
        Types|null $many,
        array $numbers,
        int $offset,
    ): static;
}
