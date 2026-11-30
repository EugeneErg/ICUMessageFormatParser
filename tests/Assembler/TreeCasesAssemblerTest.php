<?php

declare(strict_types=1);

namespace Tests\Assembler;

use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\ICUMessageFormatParser\Verification\EquivalenceChecker;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use const PHP_EOL;

/**
 * @internal
 */
final class TreeCasesAssemblerTest extends TestCase
{
    #[DataProviderExternal(MessageCorpus::class, 'equivalent')]
    #[RequiresPhpExtension('intl')]
    #[Test]
    public function rebuildsAnEquivalentMessage(string $message): void
    {
        $parser = new Parser();
        $rebuilt = (string) $parser->casesToTypes($parser->typesToCases($parser->parse($message)), new TreeCasesAssembler());

        $difference = (new EquivalenceChecker())->firstDifference($message, $rebuilt);
        $this->assertNull($difference, $rebuilt . PHP_EOL . $difference?->describe());
    }

    #[Test]
    public function putsWholeVariantsIntoLeaves(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases($parser->parse('{g, select, male {He} other {They}} left.'));

        $this->assertSame('{g, select, male {He left.} other {They left.}}', (string) (new TreeCasesAssembler())->assemble($cases));
    }

    #[Test]
    public function referencesPluralNumberExplicitlyInsideNestedSelect(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases($parser->parse('{g, select, m {He} other {She}} has {n, plural, one {# cat} other {# cats}}'));

        $this->assertSame(
            '{n, plural, one {{g, select, m {He has {n, number} cat} other {She has {n, number} cat}}} '
            . 'other {{g, select, m {He has {n, number} cats} other {She has {n, number} cats}}}}',
            (string) (new TreeCasesAssembler())->assemble($cases),
        );
    }

    #[Test]
    public function failsOnMissingVariant(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases($parser->parse('{g, select, male {He} other {They}}'));

        $this->expectException(InvalidMessageException::class);

        (new TreeCasesAssembler())->assemble(new Cases([], $cases->variator));
    }
}
