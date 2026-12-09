<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Spreadsheet;

final class SpreadsheetFormulaGuard
{
    public const array FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    public static function isFormula(string $value): bool
    {
        return '' !== $value && in_array($value[0], self::FORMULA_PREFIXES, true);
    }

    public static function neutralize(string $value): string
    {
        return self::isFormula($value) ? "'" . $value : $value;
    }
}
