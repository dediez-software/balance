<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Spreadsheet;

use App\Shared\Infrastructure\Spreadsheet\SpreadsheetFormulaGuard;
use PHPUnit\Framework\TestCase;

class SpreadsheetFormulaGuardTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function formulaPrefixes(): iterable
    {
        foreach (SpreadsheetFormulaGuard::FORMULA_PREFIXES as $prefix) {
            yield json_encode($prefix, JSON_THROW_ON_ERROR) => [$prefix];
        }
    }

    /** @dataProvider formulaPrefixes */
    public function testAValueStartingWithAFormulaPrefixIsNeutralized(string $prefix): void
    {
        $value = $prefix . 'HYPERLINK("http://x")';

        $this->assertTrue(SpreadsheetFormulaGuard::isFormula($value));
        $this->assertSame("'" . $value, SpreadsheetFormulaGuard::neutralize($value));
    }

    public function testAnEmptyValueIsNotAFormula(): void
    {
        $this->assertFalse(SpreadsheetFormulaGuard::isFormula(''));
        $this->assertSame('', SpreadsheetFormulaGuard::neutralize(''));
    }

    public function testAPlainTextIsKeptAsIs(): void
    {
        $this->assertFalse(SpreadsheetFormulaGuard::isFormula('Hotel X SL'));
        $this->assertSame('Hotel X SL', SpreadsheetFormulaGuard::neutralize('Hotel X SL'));
    }
}
