<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeVariableInterface;

use function count;

final readonly class Date implements ICUTypeInterface, ICUTypeVariableInterface
{
    public function __construct(public string $value, public DateTimeFormat|Message|string $format = DateTimeFormat::Medium)
    {
    }

    public function __toString(): string
    {
        if ($this->format instanceof Message) {
            // the formatter pattern as written: intl keeps its spaces
            return '{' . $this->value . ', date,' . $this->format . '}';
        }

        $option = $this->makeOption();

        return '{' . $this->value . ', date' . ($option === null ? '' : ', ' . $option) . '}';
    }

    public static function create(string $value, array $options = []): self
    {
        /** @var array<Pattern|string> $options */
        return new self($value, self::makeOptions($options));
    }

    /**
     * @param array<Pattern|string|Text> $options
     */
    private static function makeOptions(array $options): DateTimeFormat|Message|string
    {
        if ($options === []) {
            return DateTimeFormat::Medium;
        }

        if ($options[0] === '::') {
            unset($options[0]);

            return implode(' ', $options);
        }

        $firstOption = $options[0];

        if (count($options) === 1 && !$firstOption instanceof Text) {
            $format = DateTimeFormat::tryFrom(trim($firstOption instanceof Pattern ? $firstOption->value : $firstOption));

            if ($format !== null) {
                return $format;
            }
        }

        return Message::fromParts($options);
    }

    public function getAllVariants(array $cases = []): array
    {
        return [new Variant(types: new Types([$this]))];
    }

    public function getAllVariables(): array
    {
        return [$this->value];
    }

    public function getValue(): string
    {
        return $this->value;
    }

    private function makeOption(): string|null
    {
        if ($this->format === DateTimeFormat::Medium) {
            return null;
        }

        if ($this->format instanceof DateTimeFormat) {
            return $this->format->value;
        }

        return '::' . $this->format;
    }
}
