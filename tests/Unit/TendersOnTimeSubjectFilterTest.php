<?php

namespace Tests\Unit;

use App\Services\TendersOnTimeImportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class TendersOnTimeSubjectFilterTest extends TestCase
{
    #[DataProvider('tenderTitles')]
    public function test_out_of_scope_titles_are_rejected_before_storage(string $title, bool $expected): void
    {
        $method = new ReflectionMethod(TendersOnTimeImportService::class, 'isOutOfScopeTender');

        $this->assertSame($expected, $method->invoke(new TendersOnTimeImportService, ['title' => $title]));
    }

    public static function tenderTitles(): array
    {
        return [
            'cleaning social security offices' => ['Cleaning services for Social Security Administration offices', true],
            'building maintenance' => ['Maintenance of buildings for National Insurance Fund', true],
            'physical goods with keyword' => ['Furniture supply for the Ministry of Social Security', true],
            'civil works with budget keyword' => ['General Budget Work - road improvements', true],
            'valid pension system' => ['Implementation of pension administration system', false],
            'valid payroll services' => ['Pension payroll processing services', false],
            'valid software maintenance' => ['Maintenance of HRMS software for civil service', false],
            'valid risk product' => ['Enterprise risk management software implementation', false],
        ];
    }
}
