<?php

declare(strict_types=1);

namespace App\DataExchange\Infrastructure\Persistence\Writer;

use App\DataExchange\Domain\Model\Exportation\ExportationFormat;
use App\DataExchange\Domain\Model\Exportation\ExportWriter;
use App\DataExchange\Domain\Model\Exportation\NotExportedException;
use App\Shared\Infrastructure\Spreadsheet\SpreadsheetFormulaGuard;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\AbstractWriter;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class SpreadsheetWriter implements ExportWriter
{
    private ?AbstractWriter $writer = null;

    private ?ExportationFormat $format = null;

    public function open(string $path, ExportationFormat $format, ?string $title = null): void
    {
        $writer = match ($format) {
            ExportationFormat::Xlsx => new XlsxWriter(),
            ExportationFormat::Csv => new CsvWriter(),
            ExportationFormat::Pdf => throw new NotExportedException('PDF format is not supported by the spreadsheet writer'),
        };

        $writer->openToFile($path);

        $this->writer = $writer;
        $this->format = $format;
    }

    public function writeRow(array $cells): void
    {
        if (!$this->writer instanceof AbstractWriter) {
            throw new NotExportedException('Writer has not been opened');
        }

        $row = [];

        foreach (array_values($cells) as $value) {
            $row[] = $this->cell($value);
        }

        $this->writer->addRow(new Row($row));
    }

    private function cell(bool|float|int|string|null $value): Cell
    {
        if (!is_string($value) || !SpreadsheetFormulaGuard::isFormula($value)) {
            return Cell::fromValue($value);
        }

        return ExportationFormat::Csv === $this->format
            ? new StringCell(SpreadsheetFormulaGuard::neutralize($value), null)
            : new StringCell($value, null);
    }

    public function close(): void
    {
        $this->writer?->close();
        $this->writer = null;
        $this->format = null;
    }
}
