<?php

namespace Tests\Unit;

use App\Support\OriginalSourceReturn;
use PHPUnit\Framework\TestCase;

final class OriginalSourceReturnTest extends TestCase
{
    private const ROUTES = [
        'search' => '/sls/intelligence/tendersontime',
        'shortlist' => '/sls/intelligence/tendersontime-shortlist',
        'calendar' => '/sls/intelligence/tendersontime-calendar',
    ];

    public function test_existing_tendersontime_source_links_return_to_search(): void
    {
        $this->assertSame(
            ['url' => self::ROUTES['search'], 'label' => 'Back to TendersOnTime search'],
            OriginalSourceReturn::resolve('TendersOnTime', null, '/sls/intelligence/review', self::ROUTES)
        );
    }

    public function test_returning_to_the_shortlist_retains_page_filters_and_selected_tender(): void
    {
        $url = self::ROUTES['shortlist'].'?page=3&country=ES&q=payroll#tender-6005';
        $this->assertSame(
            ['url' => $url, 'label' => 'Back to TendersOnTime shortlist'],
            OriginalSourceReturn::resolve('TENDERSONTIME', $url, '/sls/intelligence/review', self::ROUTES)
        );
    }

    public function test_the_search_and_calendar_contexts_keep_their_query_strings(): void
    {
        foreach (['search' => '?date=2026-12-04#tender-6005', 'calendar' => '?month=2026-12&status=planning'] as $key => $query) {
            $url = self::ROUTES[$key].$query;
            $this->assertSame($url, OriginalSourceReturn::resolve('TendersOnTime', $url, '/review', self::ROUTES)['url']);
        }
    }

    public function test_regular_sources_keep_the_existing_review_destination(): void
    {
        $review = '/sls/intelligence/review?focus=ssas&region=europe';
        $this->assertSame(
            ['url' => $review, 'label' => 'Back to review'],
            OriginalSourceReturn::resolve('Other tender feed', self::ROUTES['search'], $review, self::ROUTES)
        );
    }

    public function test_unrelated_external_or_malformed_return_targets_fall_back_to_search(): void
    {
        foreach ([['unexpected'], 'https://example.com', '//example.com', '/\\example.com', '/sls/intelligence/review', '/sls/intelligence/tendersontime/../review', "/sls/intelligence/tendersontime\n", '/sls/intelligence/tendersontime-shortlist-extra'] as $url) {
            $this->assertSame(self::ROUTES['search'], OriginalSourceReturn::resolve('TendersOnTime', $url, '/review', self::ROUTES)['url']);
        }
    }
}
