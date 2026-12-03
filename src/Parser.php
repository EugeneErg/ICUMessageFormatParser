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
use EugeneErg\PegParser\Exceptions\ParseException;
use EugeneErg\PegParser\Grammar;
use EugeneErg\PegParser\Nodes\Node;
use EugeneErg\PegParser\Nodes\Token;
use EugeneErg\PegParser\Parser as PegParser;
use UnexpectedValueException;

use function assert;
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

    public const KEY = 'key';

    public const OFFSET = 'offset';

    /**
     * @deprecated no longer used: the grammar does not need a character after the message
     */
    public const END = "\u{FFFF}";

    /**
     * Types that support offset:N.
     */
    private const OFFSET_TYPES = ['plural', 'selectordinal'];

    private Grammar $grammar;

    private VariatorBuilder $variatorBuilder;

    /**
     * @param string $parserPath grammar file returning an eugene-erg/peg-parser Grammar (loaded once)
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

    private static function loadGrammar(string $path): Grammar
    {
        $grammar = require $path;

        if (!$grammar instanceof Grammar) {
            throw new UnexpectedValueException('Grammar file "' . $path . '" must return ' . Grammar::class . '.');
        }

        return $grammar;
    }

    private static function token(Node $node, string $name): Token
    {
        $token = $node->get($name);
        assert($token instanceof Token);

        return $token;
    }

    /**
     * The text of a quoted literal: its tokens joined.
     */
    private static function join(Node $node): string
    {
        return implode('', array_map(static fn (Node|Token $part): string => $part instanceof Token ? $part->value : $part->text, $node->children));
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

    private function getStructure(string $formatMessage): Node
    {
        try {
            return (new PegParser($this->grammar))->parse($formatMessage);
        } catch (ParseException $exception) {
            throw InvalidMessageException::syntax($formatMessage, $exception);
        }
    }

    /**
     * @param list<Node|Token> $children
     *
     * @return ICUTypeInterface[]
     */
    private function parsePattern(array $children): array
    {
        $result = [];
        $message = '';

        foreach ($children as $child) {
            if ($child instanceof Token && ($child->name === self::PATTERN || $child->name === self::QUOTA)) {
                $message .= $child->value;

                continue;
            }

            if ($message !== '') {
                $result[] = $this->createClass(self::PATTERN, $message);
                $message = '';
            }

            if ($child instanceof Token) {
                // "#" inside an option
                $result[] = $this->createClass(self::VARIABLE, $child->value);
            } elseif ($child->name === self::TEXT) {
                $result[] = $this->createClass(self::TEXT, self::join($child));
            } else {
                $result[] = $this->parseClass($child);
            }
        }

        if ($message !== '') {
            $result[] = $this->createClass(self::PATTERN, $message);
        }

        return $result;
    }

    private function parseClass(Node $object): ICUTypeInterface
    {
        $name = self::token($object, self::VARIABLE)->value;
        $type = $object->get(self::TYPE);

        if ($type === null) {
            return $this->createClass(self::VARIABLE, $name);
        }

        $options = $object->children[2] ?? null;
        assert($options === null || $options instanceof Node);

        return $this->createClass($type->value, $name, $options);
    }

    private function createClass(string $type, string $value, Node|null $options = null): ICUTypeInterface
    {
        $class = $this->classes[$type] ?? throw InvalidMessageException::unknownType($type);

        return $class::create($value, $options === null ? [] : $this->parseOptions($options, $type));
    }

    /**
     * @return array<string, ICUTypeInterface[]|int>|ICUTypeInterface[]|string[]
     */
    private function parseOptions(Node $options, string $type): array
    {
        return match ($options->name) {
            self::SKELETON => ['::', ...array_map(static fn (Node|Token $option): string => $option->text, $options->children)],
            self::NESTED => $this->getNestedOptions($options, $type),
            self::PATTERN => [$this->createClass(self::PATTERN, self::token($options, self::PATTERN)->value)],
            default => throw InvalidMessageException::unexpectedOptionType($options->name),
        };
    }

    /**
     * Options of plural, select and selectordinal: key => message, and offset.
     *
     * @return array<string, ICUTypeInterface[]|int>
     */
    private function getNestedOptions(Node $nested, string $type): array
    {
        $result = [];

        foreach ($nested->children as $child) {
            if ($child instanceof Token) {
                // offset:N, the first of the options
                if (!in_array($type, self::OFFSET_TYPES, true)) {
                    throw InvalidMessageException::invalidOption($child->text);
                }

                $result['offset'] = (int) ($child->groups['value'] ?? 0);

                continue;
            }

            $key = self::token($child, self::KEY)->value;

            if (isset($result[$key])) {
                throw InvalidMessageException::duplicateOption($key);
            }

            $pattern = $child->get(self::PATTERN);
            assert($pattern instanceof Node);
            $result[$key] = $this->parsePattern($pattern->children);
        }

        return $result;
    }
}
