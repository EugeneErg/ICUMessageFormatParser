<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\PegParser\Exceptions\ParseException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The syntax as ICU reads it: what php-intl accepts is parsed, and formats the same.
 *
 * @internal
 */
final class IcuSyntaxTest extends TestCase
{
    /**
     * @param array<string, float|int|string> $values
     */
    #[Test]
    #[DataProvider('provideFormatsLikeIntlCases')]
    #[RequiresPhpExtension('intl')]
    public function formatsLikeIntl(string $message, array $values, string|null $expected): void
    {
        $original = msgfmt_format_message('en', $message, $values);

        if ($expected !== null) {
            $this->assertSame($expected, $original);
        }

        $rebuilt = (string) (new Parser())->parse($message);

        $this->assertSame($original, msgfmt_format_message('en', $rebuilt, $values), $rebuilt);
    }

    /**
     * @return iterable<string, array{string, array<string, float|int|string>, string|null}>
     */
    public static function provideFormatsLikeIntlCases(): iterable
    {
        yield 'spaces around name and type' => ['{ n , number } items', ['n' => 3], '3 items'];

        yield 'spaces in a plural' => [' { n ,  plural ,  one  { # item }  other  { # items }  } ', ['n' => 2], '  2 items  '];

        yield 'closing brace at the top level' => ['a } b', [], 'a } b'];

        yield 'quote open till the end' => ["a'{b", [], 'a{b'];

        yield 'unicode name' => ['{имя}!', ['имя' => 'Ян'], 'Ян!'];

        yield 'apostrophe before # in a select' => ["{g, select, m {'#'a} other {x}}", ['g' => 'm'], "'#'a"];

        yield 'apostrophe before # in a plural' => ["{n, plural, other {'#' #}}", ['n' => 5], '# 5'];

        yield 'empty style' => ['{n, number, }', ['n' => 5], '5'];

        // dates depend on the time zone: compared with intl only
        yield 'date style with quoted text' => ["{d, date, 'on' dd.MM.yyyy 'at' HH:mm}", ['d' => 0], null];

        yield 'time style with an apostrophe' => ["{d, time, h 'o''clock'}", ['d' => 0], null];

        // intl keeps the space after the comma in the formatter pattern

        yield 'number style' => ['{n, number, #,##0.00}', ['n' => 1234.5], ' 1,234.50'];

        yield 'number style without a space' => ['{n,number,#,##0.00}', ['n' => 3], '3.00'];

        yield 'time style with spaces around' => ['{t, time,  HH:mm  }', ['t' => 0], null];

        yield 'offset' => ['{n, plural, offset:1 =0 {none} one {one more} other {# more}}', ['n' => 3], '2 more'];
    }

    #[Test]
    public function saysWhereTheErrorIs(): void
    {
        $previous = null;

        try {
            (new Parser())->parse("Hello\n{n, plural, one {x} other {y}");
        } catch (InvalidMessageException $exception) {
            $previous = $exception->getPrevious();
        }

        $this->assertInstanceOf(ParseException::class, $previous);
        $this->assertSame(2, $previous->lineNumber);
        $this->assertSame(30, $previous->column);
        $this->assertSame('Unexpected end of input at line 2, column 30, expected an option key or "}".', $previous->getMessage());
    }

    #[Test]
    public function readsALongMessage(): void
    {
        $message = str_repeat("Don't stop, it's {n, plural, one {# step} other {# steps}} away. ", 2_000);

        $types = (new Parser())->parse($message);

        $this->assertCount(4_001, $types->types);
        $this->assertSame($message, (string) $types);
    }
}
