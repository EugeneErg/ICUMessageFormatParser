<?php

declare(strict_types=1);

namespace EugeneErg\ICUMessageFormatParser;

use EugeneErg\ICUMessageFormatParser\Assembler\CasesAssemblerInterface;
use EugeneErg\ICUMessageFormatParser\Assembler\MinimalCasesAssembler;
use EugeneErg\ICUMessageFormatParser\Assembler\VariatorBuilder;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Date;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Duration;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Ordinal;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Select;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\SelectOrdinal;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\SpellOut;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Time;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variant;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\StringParser\DataTransferObjects\Result;
use EugeneErg\StringParser\DataTransferObjects\Root;
use EugeneErg\StringParser\DataTransferObjects\Value;
use EugeneErg\StringParser\Parser as StringParser;
use LogicException;
use UnexpectedValueException;

use function assert;
use function count;
use function in_array;

readonly class Parser
{
    public const TEXT = 'text';

    public const OBJECT = 'object';

    public const VARIABLE = 'variable';

    public const TYPE = 'type';

    public const OPTIONS = 'options';

    public const NESTED = 'nested';

    public const OPTION = 'option';

    public const SKELETON = 'skeleton';

    public const PATTERN = 'pattern';

    public const QUOTA = 'quota';

    /**
     * Appended to every message while parsing: the grammar decides on an apostrophe one
     * character later, and the last apostrophe of a message needs a character after it.
     * A Unicode noncharacter, so it never occurs in real text.
     */
    public const END = "\u{FFFF}";

    /**
     * Types that support offset:N.
     */
    private const OFFSET_TYPES = ['plural', 'selectordinal'];

    private Root $grammar;

    private VariatorBuilder $variatorBuilder;

    /**
     * @param string $parserPath grammar file returning a StringParser Root (loaded once)
     * @param array<string, class-string<ICUTypeInterface>> $classes argument type => class
     * @param CasesAssemblerInterface $assembler default strategy of casesToTypes()
     */
    public function __construct(
        string $parserPath = __DIR__ . '/../Template.php',
        private array $classes = [
            self::PATTERN => Pattern::class,
            self::VARIABLE => Variable::class,
            self::TEXT => Text::class,
            'select' => Select::class,
            'plural' => Plural::class,
            'selectordinal' => SelectOrdinal::class,
            'number' => Number::class,
            'date' => Date::class,
            'time' => Time::class,
            'spellout' => SpellOut::class,
            'ordinal' => Ordinal::class,
            'duration' => Duration::class,
        ],
        private CasesAssemblerInterface $assembler = new MinimalCasesAssembler(),
    ) {
        $this->grammar = self::loadGrammar($parserPath);
        $selectClasses = array_filter(
            $classes,
            static fn (string $class): bool => is_subclass_of($class, AbstractSelect::class),
        );

        /** @var array<string, class-string<AbstractSelect>> $selectClasses */
        $this->variatorBuilder = new VariatorBuilder($selectClasses);
    }

    private static function loadGrammar(string $path): Root
    {
        $root = require $path;

        if (!$root instanceof Root) {
            throw new UnexpectedValueException('Grammar file "' . $path . '" must return ' . Root::class . '.');
        }

        return $root;
    }

    public function parse(string $formatMessage): Types
    {
        $structure = $this->getStructure($formatMessage);

        return new Types($this->parsePattern($structure->children));
    }

    /**
     * Escapes plain text so that it is read literally (braces and apostrophes).
     */
    public function quote(string $text): string
    {
        return (string) preg_replace(['{\'}', '{[{}]+}'], ['\'\'', '\'$0\''], $text);
    }

    /**
     * Flattens every branch of the message into a linear variant.
     *
     * @param (callable(Variant, string): string)|null $makeKey
     */
    public function typesToCases(Types $types, callable|null $makeKey = null): Cases
    {
        $variants = $types->getAllVariants();
        $cases = [];
        $variantTypes = [];

        foreach ($variants as $intKey => $variant) {
            $key = $makeKey === null ? (string) $intKey : $makeKey($variant, (string) $intKey);
            $cases[$key] = $variant->cases;
            $variantTypes[$key] = $variant->types;
        }

        return new Cases(
            $variantTypes,
            $this->variatorBuilder->build($cases, $types->getSelectors()),
        );
    }

    /**
     * Builds one message from (possibly edited or translated) variants.
     */
    public function casesToTypes(Cases $cases, CasesAssemblerInterface|null $assembler = null): Types
    {
        return ($assembler ?? $this->assembler)->assemble($cases);
    }

    private function getStructure(string $formatMessage): Result
    {
        try {
            return (new StringParser())->parse($this->grammar, $formatMessage . self::END);
        } catch (LogicException $exception) {
            throw InvalidMessageException::syntax($formatMessage, $exception);
        }
    }

    /**
     * @param array<Result|Value> $children
     *
     * @return ICUTypeInterface[]
     */
    private function parsePattern(array $children): array
    {
        $result = [];
        $message = '';

        foreach ($children as $child) {
            if ($child->name === self::PATTERN || $child->name === self::QUOTA) {
                assert($child instanceof Value);
                $message .= str_replace(self::END, '', $child->value);
            } elseif ($child->name === self::TEXT) {
                assert($child instanceof Result);

                if ($message !== '') {
                    $result[] = $this->createClass(self::PATTERN, $message);
                    $message = '';
                }

                /** @var list<Value> $textValues */
                $textValues = $child->children;
                $result[] = $this->createClass(self::TEXT, implode('', array_map(static fn (Value $v) => $v->value, $textValues)));
            } elseif ($child->name === self::OBJECT || $child->name === self::VARIABLE) {
                assert($child instanceof Result);

                if ($message !== '') {
                    $result[] = $this->createClass(self::PATTERN, $message);
                    $message = '';
                }

                $result[] = $this->parseClass($child);
            }
        }

        if ($message !== '') {
            $result[] = $this->createClass(self::PATTERN, $message);
        }

        return $result;
    }

    private function parseClass(Result $class): ICUTypeInterface
    {
        $children = $class->children;
        $cnt = count($children);

        if ($cnt === 1) {
            assert($children[0] instanceof Value);

            return $this->createClass(self::VARIABLE, $children[0]->value);
        }

        if ($cnt === 2 || $cnt === 3) {
            assert($children[0] instanceof Value);
            assert($children[1] instanceof Value);
            $opts = $children[2] ?? null;
            assert($opts === null || $opts instanceof Result);

            return $this->createClass($children[1]->value, $children[0]->value, $opts);
        }

        throw InvalidMessageException::unexpectedStructure();
    }

    private function createClass(string $type, string $value, Result|null $options = null): ICUTypeInterface
    {
        $class = $this->classes[$type] ?? throw InvalidMessageException::unknownType($type);

        return $class::create($value, $options === null ? [] : $this->parseOptions($options, $type));
    }

    /**
     * @return array<string, ICUTypeInterface[]|int>|ICUTypeInterface[]|string[]
     */
    private function parseOptions(Result $options, string $type = ''): array
    {
        return match ($options->name) {
            self::SKELETON => $this->getSkeletonOptions($options->children),
            self::NESTED => $this->getNestedOptions($options->children, $type),
            self::PATTERN => $this->getTemplateOptions($options->children),
            default => throw InvalidMessageException::unexpectedOptionType($options->name),
        };
    }

    /**
     * @param array<Result|Value> $children
     *
     * @return string[]
     */
    private function getSkeletonOptions(array $children): array
    {
        $values = [];

        foreach ($children as $child) {
            assert($child instanceof Value);
            $values[] = $child->value;
        }

        return array_merge(['::'], $values);
    }

    /**
     * Parse nested plural/select options.
     *
     * @param array<Result|Value> $children
     *
     * @return array<string, ICUTypeInterface[]|int>
     */
    private function getNestedOptions(array $children, string $type = ''): array
    {
        $result = [];
        $supportsOffset = in_array($type, self::OFFSET_TYPES, true);
        $firstKey = true;

        foreach ($children as $child) {
            assert($child instanceof Result);
            assert($child->children[0] instanceof Value);
            $key = $child->children[0]->value;

            // StringParser glues "offset:N" with the following key (e.g. "offset:2one")
            // because its exclude mechanism strips spaces instead of stopping.
            // We split them here on the first option of offset-supporting types.
            if ($supportsOffset && $firstKey && preg_match('/\\Aoffset:(\\d+)(.+)\\z/', $key, $m) === 1) {
                $result['offset'] = (int) $m[1];
                $key = $m[2];
            } elseif ($supportsOffset && $firstKey && preg_match('/\\Aoffset:(\\d+)\\z/', $key, $m) === 1) {
                $result['offset'] = (int) $m[1];
                $firstKey = false;

                continue;
            }

            $firstKey = false;

            if (isset($result[$key])) {
                throw InvalidMessageException::duplicateOption($key);
            }

            assert($child->children[1] instanceof Result);
            $result[$key] = $this->parsePattern($child->children[1]->children);
        }

        return $result;
    }

    /**
     * @param array<Result|Value> $children
     *
     * @return ICUTypeInterface[]
     */
    private function getTemplateOptions(array $children): array
    {
        $result = [];
        $message = '';

        foreach ($children as $child) {
            if ($child->name === self::TEXT) {
                assert($child instanceof Result);

                if ($message !== '') {
                    $result[] = $this->createClass(self::PATTERN, $message);
                    $message = '';
                }

                /** @var list<Value> $textChildren */
                $textChildren = $child->children;
                $result[] = $this->createClass(self::TEXT, implode('', array_map(static fn (Value $v) => $v->value, $textChildren)));
            } else {
                assert($child instanceof Value);
                $message .= $child->value;
            }
        }

        if ($message !== '') {
            $result[] = $this->createClass(self::PATTERN, $message);
        }

        return $result;
    }
}
