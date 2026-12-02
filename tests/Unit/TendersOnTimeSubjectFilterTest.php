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
            'generic insurance' => ['Provision of Insurance Services', true],
            'UPS with clearance wording' => ['Supply and installation of APC - UPS power back-up equipment; social security clearance required', true],
            'internship notice' => ['The Social Security Commission is inviting unemployed graduates to apply for the Graduate Internship Programme', true],
            'bursary notice' => ['The Social Security Commission Development Fund is offering a bursary scheme for unemployed Namibians', true],
            'cleaning social security offices' => ['Cleaning services for Social Security Administration offices', true],
            'building maintenance' => ['Maintenance of buildings for National Insurance Fund', true],
            'physical goods with keyword' => ['Furniture supply for the Ministry of Social Security', true],
            'civil works with budget keyword' => ['General Budget Work - road improvements', true],
            'drug for medical use' => ['Supply of the Drug for Medical Use Temozolomide for the Benefit of Citizens', true],
            'medicinal products' => ['Supply of Medicinal Product(s) for Medical Use for the Benefit of Citizens', true],
            'wheelchairs' => ['Supply of Manually Driven Wheelchairs with Additional Fixation for Disabled Children for the Purpose of their Social Security', true],
            'staff recruitment with HRMS mention' => ['Recruitment of HRMS Manager for Social Security Office', true],
            'valid pension system' => ['Implementation of pension administration system', false],
            'valid medical benefits software' => ['Implementation of medical benefits administration software', false],
            'valid recruitment product' => ['Recruitment management software for the civil service', false],
            'valid payroll services' => ['Pension payroll processing services', false],
            'valid software maintenance' => ['Maintenance of HRMS software for civil service', false],
            'valid risk product' => ['Enterprise risk management software implementation', false],
        ];
    }

    #[DataProvider('productScopeExamples')]
    public function test_preview_requires_a_relevant_product_or_consulting_scope(string $title, string $description, bool $expected): void
    {
        $method = new ReflectionMethod(TendersOnTimeImportService::class, 'hasRelevantProductScope');

        $this->assertSame($expected, $method->invoke(new TendersOnTimeImportService, [
            'title' => $title,
            'description' => $description,
        ]));
    }

    public static function productScopeExamples(): array
    {
        return [
            'earthworks for social security buyer' => ['Call for Market Dialogue: Earthworks', 'Mexican Institute of Social Security', false],
            'diesel for medical units' => ['Contracting of the Supply Service of Low Sulfur Industrial Diesel to Medical Units of the Mexican Institute of Social Security', '', false],
            'patient transfer' => ['Transfer of Patients in Intensive Care Medical Care Ambulance', 'Social security purchaser', false],
            'clinical laboratory' => ['Comprehensive Medical Service of Clinical Laboratory Studies, Year 2027', 'Mexican Institute of Social Security', false],
            'recruitment services' => ['Recruitment of staff for social security offices', '', false],
            'named HRMS system' => ['Implementation of HRMS', '', true],
            'pension system' => ['Procurement of Pension Management System', '', true],
            'national insurance system' => ['Implementation of National Insurance System', '', true],
            'general provident fund system' => ['Centralized General Provident Fund Management System Software', '', true],
            'national provident fund system' => ['National Provident Fund Management System Software', '', true],
            'provident fund in description' => ['Software development services', 'Implementation of a general provident fund management system', true],
            'budgeting software' => ['Budgeting software implementation', '', true],
            'recruitment management software' => ['Recruitment management software', '', true],
            'consulting on pension administration' => ['Consultancy for pension administration reform', '', true],
            'generic consulting with specific description' => ['Technical assistance', 'Design of a social security administration system', true],
            'generic software with specific description' => ['Software development services', 'Implementation of a pension administration system', true],
            'hospital software for social security buyer' => ['Hospital software implementation', 'Mexican Institute of Social Security', false],
            'Belgian shortlist HRIS' => ['Hris Software', '', true],
            'UK shortlist LMS' => ['Learning Management System (Lms) for Together Housing Association', '', true],
            'German shortlist LMS' => ['Introduction and Operation of a Central Learning Management System', '', true],
            'German shortlist ERP' => ['Platform-Based Saas Application Landscape for Enterprise Resource Planning (Erp) with an Integrated Psa/Erp Core System', '', true],
            'Vietnamese shortlist training software' => ['Supplement, Upgrade and Expand Training Management Software System on Revenue Management, Payment and Electronic Invoice Issuance', '', true],
            'payroll software' => ['Payroll software procurement', '', true],
            'time and attendance system' => ['Time and attendance system implementation', '', true],
            'time ampersand attendance system' => ['Time & attendance system implementation', '', true],
            'time tracking software' => ['Time tracking software', '', true],
            'absence management software' => ['Absence management software', '', true],
            'leave management software' => ['Leave management software', '', true],
            'benefits software' => ['Benefits administration software', '', true],
            'benefit payment system' => ['Benefit payment system', '', true],
            'leave tracking system' => ['Leave tracking system', '', true],
            'performance management system' => ['Performance management system', '', true],
            'competency management software' => ['Competency management software', '', true],
            'risk management software' => ['Risk management software', '', true],
            'training services without a system' => ['Training services for social security staff', '', false],
        ];
    }

    public function test_social_security_clearance_does_not_match_as_a_tender_subject(): void
    {
        $method = new ReflectionMethod(TendersOnTimeImportService::class, 'matchableText');
        $text = $method->invoke(new TendersOnTimeImportService, 'UPS equipment. Social security clearance and NSSF certificate required.');

        $this->assertStringNotContainsString('social security', $text);
        $this->assertStringNotContainsString('nssf', $text);
    }

    public function test_provident_fund_matches_without_a_national_modifier(): void
    {
        $method = new ReflectionMethod(TendersOnTimeImportService::class, 'textMatchesTerm');
        $service = new TendersOnTimeImportService;

        $this->assertTrue($method->invoke($service, 'centralized general provident fund management system software', 'provident fund'));
        $this->assertTrue($method->invoke($service, 'national provident fund management system software', 'provident fund'));
    }

    public function test_cn_in_and_ru_remain_excluded_with_other_country_overrides(): void
    {
        $method = new ReflectionMethod(TendersOnTimeImportService::class, 'excludedCountryIsos');

        $this->assertSame(['GB', 'CN', 'IN', 'RU'], $method->invoke(new TendersOnTimeImportService, 'GB'));
    }

    public function test_preview_and_saved_metadata_retain_the_tender_description_and_raw_fields(): void
    {
        $method = new ReflectionMethod(TendersOnTimeImportService::class, 'normalizeTender');
        $tender = $method->invoke(new TendersOnTimeImportService, [
            'tot_id' => '123',
            'title' => 'Pension administration system',
            'description' => 'Implementation of a new pension platform.',
            'country_iso' => 'GB',
            'notice_document' => 'https://example.org/notice.pdf',
            'extra_provider_field' => 'Supplier briefing',
        ], '2026-11-26');

        $this->assertSame('Implementation of a new pension platform.', $tender['description']);
        $this->assertSame('Supplier briefing', $tender['raw_api_record']['extra_provider_field']);
        $this->assertSame('https://example.org/notice.pdf', $tender['source_url']);
    }

    public function test_non_http_document_links_are_not_exposed(): void
    {
        $method = new ReflectionMethod(TendersOnTimeImportService::class, 'normalizeTender');
        $tender = $method->invoke(new TendersOnTimeImportService, [
            'title' => 'Pension administration system',
            'country_iso' => 'GB',
            'notice_document' => 'javascript:alert(1)',
            'additional_documents' => ['https://example.org/notice.pdf'],
        ], '2026-11-26');

        $this->assertSame('https://example.org/notice.pdf', $tender['source_url']);
        $this->assertSame('', $tender['metadata']['notice_document']);
    }
}
