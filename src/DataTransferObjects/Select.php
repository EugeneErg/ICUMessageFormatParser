<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;

use function is_array;

final readonly class Select extends AbstractSelect
{
    /**
     * @param array<array-key, Types> $options
     */
    public function __construct(string $value, public Types $other, public array $options)
    {
        parent::__construct($value);
    }

    public function __toString(): string
    {
        $options = [];

        foreach ($this->getOptions() as $key => $value) {
            $options[] = $key . ' {' . $value . '}';
        }

        return '{' . $this->value . ', select, ' . implode(' ', $options) . '}';
    }

    public static function getName(): string
    {
        return 'select';
    }

    /**
     * `#` has no special meaning inside a select (ICU replaces it only directly
     * inside a plural/selectordinal sub-message), so it is kept as literal text.
     */
    public static function create(string $value, array $options = []): self
    {
        $types = [];

        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                throw InvalidMessageException::invalidOption((string) $key);
            }

            $types[$key] = Types::fromList($option, (string) $key)->literalHash();
        }

        if (!isset($types[self::OTHER])) {
            throw InvalidMessageException::missingOther(self::getName(), $value);
        }

        $other = $types[self::OTHER];
        unset($types[self::OTHER]);

        return new self($value, $other, $types);
    }

    public function withOptions(array $options): static
    {
        if (!isset($options[self::OTHER])) {
            throw InvalidMessageException::missingOther(self::getName(), $this->value);
        }

        $other = $options[self::OTHER];
        unset($options[self::OTHER]);

        return new self($this->value, $other, $options);
    }

    public function getOptions(): array
    {
        $result = $this->options;
        $result[self::OTHER] = $this->other;

        return $result;
    }
}
