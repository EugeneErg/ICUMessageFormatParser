<?php

declare(strict_types=1);

namespace Tests\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Select;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variant;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class TypesOperationsTest extends TestCase
{
    #[Test]
    public function normalizeMergesAdjacentLiterals(): void
    {
        $types = (new Types([new Pattern('a'), new Pattern('b'), new Text('{'), new Text('}'), new Variable('x'), new Pattern('c')]))->normalize();

        $this->assertSame(['ab', "'{}'", '{x}', 'c'], array_map('strval', $types->types));
    }

    #[Test]
    public function bindHashTurnsUnquotedHashIntoTheVariable(): void
    {
        $types = (new Types([new Pattern('# of #'), new Variable('#'), new Text('#')]))->bindHash('n');

        $this->assertSame('{n} of {n}{n}\'#\'', (string) $types);
    }

    #[Test]
    public function literalHashTurnsHashVariableIntoText(): void
    {
        $this->assertSame('a#b', (string) (new Types([new Pattern('a'), new Variable('#'), new Pattern('b')]))->literalHash());
    }

    #[Test]
    public function mapDeepVisitsNestedOptions(): void
    {
        $types = (new Parser())->parse('x {g, select, m {y} other {z}}');
        $upper = $types->mapDeep(static fn (ICUTypeInterface $t): ICUTypeInterface => $t instanceof Pattern ? new Pattern(strtoupper($t->value)) : $t);

        $this->assertSame('X {g, select, m {Y} other {Z}}', (string) $upper);
    }

    #[Test]
    public function getSelectorsFindsNestedArguments(): void
    {
        $types = (new Parser())->parse('{g, select, m {{n, plural, other {#}}} other {}}');

        $this->assertSame(['select|g', 'plural|n'], array_keys($types->getSelectors()));
    }

    #[Test]
    public function numericPluralArgumentsOutsideTheirHash(): void
    {
        $types = new Types([
            new Variable('n'),
            new Pattern(' '),
            Plural::create('n', ['other' => [new Variable('#'), new Pattern(' '), Select::create('g', ['other' => [new Variable('n')]])]]),
        ]);

        $this->assertSame(
            '{n, number} {n, plural, other {# {g, select, other {{n, number}}}}}',
            (string) $types->withNumericPluralArguments(),
        );
        $this->assertSame([], (new Types([new Variable('x')]))->withNumericPluralArguments()->getSelectors());
        $this->assertInstanceOf(Number::class, $types->withNumericPluralArguments()->types[0]);
    }

    #[Test]
    public function fromListValidatesElements(): void
    {
        $this->assertTrue(Types::fromList([], 'x')->isEmpty());
        $this->expectException(InvalidMessageException::class);
        Types::fromList([new Pattern('a'), 'b'], 'x');
    }

    #[Test]
    public function splitHashKeepsEveryHashApart(): void
    {
        $this->assertSame(['a', '#', '#', 'b'], Types::splitHash('a##b'));
        $this->assertSame([], Types::splitHash(''));
    }

    #[Test]
    public function sameVariableInTwoSelectsIsConsistent(): void
    {
        $types = (new Parser())->parse('{a, select, x {X} other {O}}-{a, select, y {Y} other {P}}');

        $this->assertSame(['X-P', 'O-Y', 'O-P'], array_map(static fn (Variant $v): string => (string) $v->types, $types->getAllVariants()));
    }

    #[Test]
    public function legacyNullChoiceMeansOther(): void
    {
        $left = new Variant(new Types([new Pattern('a')]), ['select' => ['g' => null]]);
        $right = new Variant(new Types([new Pattern('b')]), ['select' => ['g' => 'm']]);
        $both = new Variant(new Types(), ['select' => ['g' => null]]);

        $this->assertSame('m', $left->merge($right)?->cases['select']['g']);
        $this->assertSame([], $left->merge($both)?->cases['select']['g']);
        $this->assertNull((new Variant(cases: ['select' => ['g' => 'x']]))->merge(new Variant(cases: ['select' => ['g' => 'y']])));
        $this->assertNull((new Variant(cases: ['select' => ['g' => ['x']]]))->merge(new Variant(cases: ['select' => ['g' => 'x']])));
    }
}
