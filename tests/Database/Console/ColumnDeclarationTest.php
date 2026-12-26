<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Console;

use Hypervel\Database\Console\ColumnDeclaration;
use Hypervel\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

class ColumnDeclarationTest extends TestCase
{
    #[TestWith(['int', '5', '5'])]
    #[TestWith(['int', '-1', '-1'])]
    // Written as digits, PHP would read the lowest int as a float.
    #[TestWith(['int', '-9223372036854775808', 'PHP_INT_MIN'])]
    #[TestWith(['int', '1.0', null])]
    #[TestWith(['int', 'abc', null])]
    #[TestWith(['bool', '1', 'true'])]
    #[TestWith(['bool', 'false', 'false'])]
    #[TestWith(['bool', '2', null])]
    #[TestWith(['float', '0.5', '0.5'])]
    #[TestWith(['float', '1', '1.0'])]
    #[TestWith(['float', '1e500', null])]
    #[TestWith(['float', 'NaN', null])]
    #[TestWith(['decimal', '1.5', "'1.50'"])]
    #[TestWith(['decimal', '1.555', null])]
    #[TestWith(['string', "it's", "'it\\'s'"])]
    #[TestWith(['string', '', "''"])]
    // A control character is not written into the source.
    #[TestWith(['string', "a\nb", null])]
    #[TestWith(['string', "a\tb", null])]
    #[TestWith(['array', '[]', null])]
    #[TestWith([null, '5', null])]
    public function testAConstantTableDefaultIsWrittenAsAPhpLiteral(?string $type, string $literal, ?string $expected): void
    {
        $this->assertSame($expected, ColumnDeclaration::phpDefault($type, $literal, 2));
    }
}
