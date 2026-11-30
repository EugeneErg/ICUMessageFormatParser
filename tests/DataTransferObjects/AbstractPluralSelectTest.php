<?php

declare(strict_types=1);

namespace Tests\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Select;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\SelectOrdinal;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class AbstractPluralSelectTest extends TestCase
{
    #[Test]
    public function quotesLiteralHashAtTopLevel(): void
    {
        $plural = (new Plural('n', new Types([new Pattern('#tag')])))->withOptions(['other' => new Types([new Pattern('a #b')])]);

        $this->assertSame("{n, plural, other {a '#'b}}", (string) $plural);
    }

    #[Test]
    public function numberInsideNestedSelectIsExplicit(): void
    {
        $plural = new Plural('n', new Types([
            Select::create('g', ['other' => [new Variable('n'), new Pattern(' x')]]),
        ]));

        $this->assertSame('{n, plural, other {{g, select, other {{n, number} x}}}}', (string) $plural);
    }

    #[Test]
    public function hashInsideNestedSelectIsLiteral(): void
    {
        $types = (new Parser())->parse('{n, plural, other {{g, select, other {# x}}}}');

        $this->assertSame('{n, plural, other {{g, select, other {# x}}}}', (string) $types);
        $this->assertSame('# x', (string) $types->getAllVariants()[0]->types);
    }

    #[Test]
    public function withOptionsKeepsOffsetAndSortsKeys(): void
    {
        $plural = Plural::create('n', ['offset' => 1, 'other' => [new Pattern('#')]]);
        $rebuilt = $plural->withOptions([
            'one' => new Types([new Pattern('one')]),
            '=0' => new Types([new Pattern('zero')]),
            'other' => new Types([new Pattern('many')]),
        ]);

        $this->assertSame('{n, plural, offset:1 =0 {zero} one {one} other {many}}', (string) $rebuilt);
    }

    #[Test]
    public function selectOrdinalSharesBehaviour(): void
    {
        $ordinal = SelectOrdinal::create('n', ['offset' => 2, 'one' => [new Pattern('#st')], 'other' => [new Pattern('#th')]]);

        $this->assertSame('{n, selectordinal, offset:2 one {#st} other {#th}}', (string) $ordinal);
        $this->assertSame('{n, selectordinal, offset:2 other {x}}', (string) $ordinal->withOptions(['other' => new Types([new Pattern('x')])]));
    }

    #[Test]
    public function withOptionsRequiresOther(): void
    {
        $this->expectException(InvalidMessageException::class);

        Plural::create('n', [])->withOptions(['one' => new Types()]);
    }

    #[Test]
    public function rejectsUnknownOptions(): void
    {
        $this->expectException(InvalidMessageException::class);
        $this->expectExceptionMessage('Invalid option "lots".');

        Plural::create('n', [])->withOptions(['lots' => new Types(), 'other' => new Types()]);
    }

    #[Test]
    public function rejectsNonListOptions(): void
    {
        $this->expectException(InvalidMessageException::class);

        Plural::create('n', ['other' => 'text']);
    }

    #[Test]
    public function rejectsForeignElements(): void
    {
        $this->expectException(InvalidMessageException::class);

        Plural::create('n', ['other' => ['text']]);
    }

    #[Test]
    public function selectRequiresOther(): void
    {
        $this->expectException(InvalidMessageException::class);
        $this->expectExceptionMessage('The "select" argument "g" requires an "other" option.');

        Select::create('g', ['male' => [new Pattern('He')]]);
    }

    #[Test]
    public function selectWithOptionsRequiresOther(): void
    {
        $this->expectException(InvalidMessageException::class);

        Select::create('g', ['other' => []])->withOptions(['x' => new Types()]);
    }

    #[Test]
    public function selectRejectsNonListOptions(): void
    {
        $this->expectException(InvalidMessageException::class);

        Select::create('g', ['other' => 5]);
    }

    #[Test]
    public function mapOptionsPassesKeys(): void
    {
        $select = Select::create('g', ['m' => [], 'other' => []]);
        $mapped = $select->mapOptions(static fn (Types $types, string $key): Types => new Types([new Pattern($key)]));

        $this->assertSame('{g, select, m {m} other {other}}', (string) $mapped);
        $this->assertSame('select|g', $select->getDimension());
    }

    #[Test]
    public function otherVariantListsExcludedOptions(): void
    {
        $variants = Select::create('g', ['m' => [], 'f' => [], 'other' => []])->getAllVariants();

        $this->assertSame(['m', 'f'], $variants[2]->cases['select']['g']);
    }
}
