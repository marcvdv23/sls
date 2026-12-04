<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class TendersOnTimeEmailAlertReader
{
    public function read(UploadedFile $file): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file->getRealPath()) !== true) {
            throw new RuntimeException('The alert workbook could not be opened.');
        }

        try {
            foreach (['xl/sharedStrings.xml', 'xl/worksheets/sheet1.xml'] as $part) {
                $stat = $zip->statName($part);
                if ($stat !== false && ($stat['size'] ?? 0) > 15_000_000) {
                    throw new RuntimeException('The alert workbook is too large to review.');
                }
            }
            $shared = [];
            $stringsXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($stringsXml !== false) {
                $strings = $this->xml($stringsXml);
                foreach ($strings->xpath('//*[local-name()="si"]') ?: [] as $string) {
                    $parts = $string->xpath('.//*[local-name()="t"]') ?: [];
                    $shared[] = implode('', array_map(fn ($part) => (string) $part, $parts));
                }
            }

            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                throw new RuntimeException('The alert workbook has no first worksheet.');
            }
            $sheet = $this->xml($sheetXml);
            $rows = [];
            foreach ($sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $row) {
                $cells = [];
                foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                    $column = preg_replace('/[^A-Z]/', '', (string) $cell['r']);
                    $index = $this->columnIndex($column);
                    $value = $cell->xpath('./*[local-name()="v"]');
                    $text = isset($value[0]) ? (string) $value[0] : '';
                    if ((string) $cell['t'] === 's') {
                        $text = $shared[(int) $text] ?? '';
                    } elseif ((string) $cell['t'] === 'inlineStr') {
                        $parts = $cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') ?: [];
                        $text = implode('', array_map(fn ($part) => (string) $part, $parts));
                    }
                    $cells[$index] = trim($text);
                }
                $rows[] = $cells;
            }
            $headers = array_shift($rows) ?? [];
            foreach (['TOT_ID', 'Country', 'Summary', 'Published_Date', 'Tender_Document'] as $required) {
                if (! in_array($required, $headers, true)) {
                    throw new RuntimeException('This is not a TendersOnTime email-alert workbook: missing ' . $required . '.');
                }
            }

            return array_values(array_filter(array_map(function (array $cells) use ($headers) {
                $record = [];
                foreach ($headers as $column => $header) {
                    if ($header !== '') {
                        $record[$header] = $cells[$column] ?? '';
                    }
                }

                return filled($record['TOT_ID'] ?? null) ? $record : null;
            }, $rows)));
        } finally {
            $zip->close();
        }
    }

    private function xml(string $content): SimpleXMLElement
    {
        if (strlen($content) > 15_000_000) {
            throw new RuntimeException('The alert workbook is too large to review.');
        }
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);
        if (! $xml) {
            throw new RuntimeException('The alert workbook contains invalid worksheet data.');
        }

        return $xml;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }
}
