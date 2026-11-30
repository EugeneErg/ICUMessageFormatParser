<?php

declare(strict_types=1);

namespace Tests\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\SelectOrdinal;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class OffsetVariantsTest extends TestCase
{
    private const PARTY = '{guests, plural, offset:1 =0 {{host} does not give a party.} =1 {{host} invites {guest}.} '
        . 'other {{host} invites {guest} and # other people.}}';

    #[Test]
    public function variantKeepsTheOffsetNumber(): void
    {
        $variants = (new Parser())->parse(self::PARTY)->getAllVariants();

        $this->assertSame(
            '{host} invites {guest} and {guests, plural, offset:1 other {#}} other people.',
            (string) $variants[2]->types,
        );
    }

    #[RequiresPhpExtension('intl')]
    #[Test]
    public function standaloneVariantFormatsLikeTheOriginal(): void
    {
        $variants = (new Parser())->parse(self::PARTY)->getAllVariants();
        $values = ['guests' => 4, 'host' => 'Ann', 'guest' => 'Bob'];

        $this->assertSame('Ann invites Bob and 3 other people.', msgfmt_format_message('en', (string) $variants[2]->types, $values));
        $this->assertSame('Ann invites Bob and 3 other people.', msgfmt_format_message('en', self::PARTY, $values));
    }

    #[Test]
    public function rebuildTurnsTheStandInBackIntoHash(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases($parser->parse(self::PARTY));

        $this->assertSame(self::PARTY, (string) $parser->casesToTypes($cases, new TreeCasesAssembler()));
        $this->assertSame(
            '{host} {guests, plural, offset:1 =0 {does not give a party} =1 {invites {guest}} other {invites {guest} and # other people}}.',
            (string) $parser->casesToTypes($cases),
        );
    }

    #[Test]
    public function withoutOffsetTheVariantUsesThePlainVariable(): void
    {
        $variants = (new Parser())->parse('{n, plural, one {# item} other {# items}}')->getAllVariants();

        $this->assertSame('{n} items', (string) $variants[1]->types);
    }

    #[Test]
    public function standInIsAtomic(): void
    {
        $standIn = Plural::create('n', ['offset' => 2, 'other' => [new Variable('#')]]);
        $variants = $standIn->getAllVariants();

        $this->assertCount(1, $variants);
        $this->assertSame([], $variants[0]->cases);
        $this->assertSame('{n, plural, offset:2 other {#}}', (string) $variants[0]->types);
    }

    #[Test]
    public function recognisesOnlyItsOwnStandIn(): void
    {
        $plural = Plural::create('n', ['offset' => 1, 'other' => [new Pattern('x')]]);
        $standIn = Plural::create('n', ['offset' => 1, 'other' => [new Variable('#')]]);

        $this->assertTrue($standIn->isOffsetNumberOf($plural));
        $this->assertFalse(Plural::create('n', ['offset' => 2, 'other' => [new Variable('#')]])->isOffsetNumberOf($plural));
        $this->assertFalse(Plural::create('m', ['offset' => 1, 'other' => [new Variable('#')]])->isOffsetNumberOf($plural));
        $this->assertFalse(Plural::create('n', ['offset' => 1, 'one' => [], 'other' => [new Variable('#')]])->isOffsetNumberOf($plural));
        $this->assertFalse(Plural::create('n', ['offset' => 1, 'other' => [new Variable('#'), new Pattern('!')]])->isOffsetNumberOf($plural));
        $this->assertFalse(Plural::create('n', ['offset' => 1, 'other' => [new Pattern('#')]])->isOffsetNumberOf(Plural::create('n', ['other' => []])));
        $this->assertFalse(SelectOrdinal::create('n', ['offset' => 1, 'other' => [new Variable('#')]])->isOffsetNumberOf($plural));
        $this->assertFalse(Plural::create('n', ['offset' => 1, '=1' => [], 'other' => [new Variable('#')]])->isOffsetNumberOf($plural));
    }

    #[Test]
    public function standInInsideItsPluralPrintsAsHash(): void
    {
        $standIn = Plural::create('n', ['offset' => 1, 'other' => [new Variable('#')]]);
        $plural = (new Plural('n', new Types(), offset: 1))->withOptions(['other' => new Types([$standIn, new Pattern(' left')])]);

        $this->assertSame('{n, plural, offset:1 other {# left}}', (string) $plural);
    }
}
