<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\ICUMessageFormatParser\Assembler\CasesAssemblerInterface;
use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variant;
use EugeneErg\ICUMessageFormatParser\Exceptions\ExceptionInterface;
use EugeneErg\ICUMessageFormatParser\Exceptions\InvalidMessageException;
use EugeneErg\ICUMessageFormatParser\Parser;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @internal
 */
final class ParserBehaviourTest extends TestCase
{
    #[Test]
    public function casesToTypesIsMinimalByDefault(): void
    {
        $parser = new Parser();
        $message = '{g, select, male {He} other {They}} left.';

        $this->assertSame($message, (string) $parser->casesToTypes($parser->typesToCases($parser->parse($message))));
    }

    #[Test]
    public function assemblerCanBeChosenPerCallOrInjected(): void
    {
        $cases = (new Parser())->typesToCases((new Parser())->parse('{g, select, male {He} other {They}} left.'));
        $expected = '{g, select, male {He left.} other {They left.}}';

        $this->assertSame($expected, (string) (new Parser())->casesToTypes($cases, new TreeCasesAssembler()));
        $this->assertSame($expected, (string) (new Parser(assembler: new TreeCasesAssembler()))->casesToTypes($cases));
    }

    #[Test]
    public function customAssemblerIsUsed(): void
    {
        $assembler = new class() implements CasesAssemblerInterface {
            public function assemble(Cases $cases): Types
            {
                return new Types([new Pattern('custom')]);
            }
        };

        $this->assertSame('custom', (string) (new Parser())->casesToTypes(new Cases([], new Types()), $assembler));
    }

    #[Test]
    public function makeKeyIsUsedForVariantsAndVariator(): void
    {
        $parser = new Parser();
        $cases = $parser->typesToCases(
            $parser->parse('{g, select, male {He} other {They}}'),
            static fn (Variant $variant, string $key): string => 'k' . $key,
        );

        $this->assertSame(['k0', 'k1'], array_keys($cases->types));
        $this->assertSame('{g, select, male {He} other {They}}', (string) $parser->casesToTypes($cases));
    }

    #[Test]
    public function syntaxErrorsAreDomainExceptions(): void
    {
        $exception = null;

        try {
            (new Parser())->parse('{unclosed');
        } catch (ExceptionInterface $caught) {
            $exception = $caught;
        }

        $this->assertInstanceOf(InvalidMessageException::class, $exception);
        $this->assertInstanceOf(LogicException::class, $exception->getPrevious());
        $this->assertStringContainsString('{unclosed', $exception->getMessage());
    }

    #[Test]
    public function unknownArgumentTypeIsReported(): void
    {
        $this->expectException(InvalidMessageException::class);
        $this->expectExceptionMessage('Unknown argument type "gender".');

        (new Parser())->parse('{g, gender}');
    }

    #[Test]
    public function duplicateOptionsAreRejected(): void
    {
        $this->expectException(InvalidMessageException::class);
        $this->expectExceptionMessage('Duplicate option key "a".');

        (new Parser())->parse('{g, select, a {x} a {y} other {z}}');
    }

    #[Test]
    public function grammarFileMustReturnRoot(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'grammar');
        $this->assertIsString($file);
        file_put_contents($file, '<?php return 1;');

        try {
            $this->expectException(UnexpectedValueException::class);
            new Parser($file);
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function exceptionFactoriesDescribeTheProblem(): void
    {
        $this->assertSame('Unexpected structure.', InvalidMessageException::unexpectedStructure()->getMessage());
        $this->assertSame('Unexpected option type "x".', InvalidMessageException::unexpectedOptionType('x')->getMessage());
        $this->assertSame('Duplicate option key "a".', InvalidMessageException::duplicateOption('a')->getMessage());
    }
}
