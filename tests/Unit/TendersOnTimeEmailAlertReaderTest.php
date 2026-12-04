<?php

namespace Tests\Unit;

use App\Services\TendersOnTimeEmailAlertReader;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class TendersOnTimeEmailAlertReaderTest extends TestCase
{
    public function test_reads_shared_strings_and_sparse_columns_from_alert_workbook(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tot-alert-');
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>TOT_ID</t></si><si><t>Country</t></si><si><t>Summary</t></si><si><t>Published_Date</t></si><si><t>Tender_Document</t></si><si><t>Spain</t></si><si><t>Payroll system</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c><c r="E1" t="s"><v>4</v></c></row><row r="2"><c r="A2"><v>12345</v></c><c r="B2" t="s"><v>5</v></c><c r="C2" t="s"><v>6</v></c><c r="D2" t="inlineStr"><is><t>2026-12-02</t></is></c><c r="E2" t="inlineStr"><is><t>https://example.org/tender</t></is></c></row></sheetData></worksheet>');
        $zip->close();

        try {
            $rows = (new TendersOnTimeEmailAlertReader())->read(new UploadedFile($path, 'alert.xlsx', null, null, true));
            $this->assertCount(1, $rows);
            $this->assertSame('12345', $rows[0]['TOT_ID']);
            $this->assertSame('Spain', $rows[0]['Country']);
            $this->assertSame('Payroll system', $rows[0]['Summary']);
            $this->assertSame('2026-12-02', $rows[0]['Published_Date']);
        } finally {
            unlink($path);
        }
    }
}
