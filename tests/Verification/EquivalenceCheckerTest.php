<?php

declare(strict_types=1);

namespace Tests\Verification;

use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\ICUMessageFormatParser\Verification\EquivalenceChecker;
use EugeneErg\ICUMessageFormatParser\Verification\SampleValues;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[RequiresPhpExtension('intl')]
final class EquivalenceCheckerTest extends TestCase
{
    #[Test]
    public function equivalentMessages(): void
    {
        $this->assertTrue((new EquivalenceChecker())->areEquivalent(
            '{g, select, m {He} other {They}} left',
            '{g, select, m {He left} other {They left}}',
        ));
    }

    #[Test]
    public function reportsTheFirstDifference(): void
    {
        $difference = (new EquivalenceChecker())->firstDifference(
            '{n, plural, one {# item} other {# items}}',
            '{n, plural, other {# items}}',
        );

        $this->assertNotNull($difference);
        $this->assertSame(['n' => 1], $difference->values);
        $this->assertSame('1 item', $difference->expected);
        $this->assertSame('1 items', $difference->actual);
        $this->assertSame('{"n":1}: expected \'1 item\', got \'1 items\'', $difference->describe());
    }

    #[Test]
    public function reportsInvalidMessages(): void
    {
        $difference = (new EquivalenceChecker())->firstDifference('{n, plural, other {#}}', '{n, select, x {a}}');

        $this->assertNotNull($difference);
        $this->assertSame('invalid message', $difference->reason);
        $this->assertNull($difference->actual);
        $this->assertStringEndsWith('(invalid message)', $difference->describe());
    }

    #[Test]
    public function usesGivenValues(): void
    {
        $checker = new EquivalenceChecker();

        $this->assertNull($checker->firstDifference('a', 'a', 'en', ['a' => []]));
        $this->assertNull($checker->firstDifference('{a}', '{a}', 'en', ['a' => ['v']]));
        $this->assertSame(['a' => 'v'], $checker->firstDifference('{a}', '{a}x', 'en', ['a' => ['v']])?->values);
    }

    #[Test]
    public function samplesLargeGridsEvenly(): void
    {
        $checker = new EquivalenceChecker(maxCombinations: 3);

        $this->assertNull($checker->firstDifference('{a}{b}', '{a}{b}', 'en', ['a' => ['1', '2', '3'], 'b' => ['x', 'y', 'z']]));
    }

    #[Test]
    public function samplesReachEveryBranch(): void
    {
        $samples = (new SampleValues())->forTypes((new Parser())->parse(
            '{g, select, m {} other {}} {n, plural, offset:1 =7 {} other {}} {x} {p, number} {d, date} {t, time} {s, spellout} {o, ordinal} {u, duration}',
        ));

        $this->assertSame(['m', SampleValues::UNKNOWN_OPTION], $samples['g']);
        $this->assertContains(7, $samples['n']);
        $this->assertContains(8, $samples['n']);
        $this->assertContains(1.5, $samples['n']);
        $this->assertSame([SampleValues::TEXT], $samples['x']);
        $this->assertSame([SampleValues::TIMESTAMP], $samples['d']);
        $this->assertSame([SampleValues::TIMESTAMP], $samples['t']);
        $this->assertContains(1234.5, $samples['p']);
        $this->assertContains(21, $samples['s']);
        $this->assertContains(21, $samples['o']);
        $this->assertContains(21, $samples['u']);
    }
}
