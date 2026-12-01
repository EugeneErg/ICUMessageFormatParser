<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\Parser;
use MessageFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Apostrophes follow ICU (ApostropheMode DOUBLE_OPTIONAL): a single apostrophe starts quoted
 * text only before a syntax character — { or } anywhere, # inside a plural pattern.
 *
 * @internal
 */
final class ApostropheTest extends TestCase
{
    /**
     * @param array<string, int|string> $values
     */
    #[DataProvider('provideApostrophesMeanWhatIcuMeansCases')]
    #[Test]
    public function apostrophesMeanWhatIcuMeans(string $message, array $values, string $expected): void
    {
        $parser = new Parser();

        $this->assertSame($expected, MessageFormatter::formatMessage('en', $message, $values), 'what ICU itself prints');
        $this->assertSame($expected, MessageFormatter::formatMessage('en', (string) $parser->parse($message), $values), 'the parsed message prints the same');
    }

    /**
     * @return iterable<string, array{string, array<string, int|string>, string}>
     */
    public static function provideApostrophesMeanWhatIcuMeansCases(): iterable
    {
        yield 'plain apostrophe' => ["Don't stop", [], "Don't stop"];

        yield 'two apostrophes in words' => ["It's {name}'s turn", ['name' => 'Ann'], "It's Ann's turn"];

        yield 'apostrophe at the end' => ["the users'", [], "the users'"];

        yield 'doubled apostrophe' => ["a''b", [], "a'b"];

        yield 'quoted brace' => ["'{'literal'}'", [], '{literal}'];

        yield 'quoted text with an apostrophe' => ["'{it''s}'", [], "{it's}"];

        yield 'hash at the top level is text' => ["Don't '#1", [], "Don't '#1"];

        yield 'inside a plural' => ["{n, plural, one {Don't # 'x} other {Don't '#' #}}", ['n' => 3], "Don't # 3"];

        yield 'inside a select' => ["{g, select, other {She's {name}'s friend}}", ['g' => 'x', 'name' => 'Bo'], "She's Bo's friend"];
    }

    #[Test]
    public function quotedTextIsOneTextPart(): void
    {
        $types = (new Parser())->parse("'{it''s}'")->types;

        $this->assertCount(1, $types);
        $this->assertInstanceOf(Text::class, $types[0]);
        $this->assertSame("{it's}", $types[0]->value);
    }

    #[Test]
    public function quotedTextRoundTrips(): void
    {
        $parser = new Parser();

        $this->assertSame("Don't stop", MessageFormatter::formatMessage('en', (string) $parser->parse($parser->quote("Don't stop")), []));
        $this->assertSame("{it's}", MessageFormatter::formatMessage('en', (string) $parser->parse($parser->quote("{it's}")), []));
    }
}
