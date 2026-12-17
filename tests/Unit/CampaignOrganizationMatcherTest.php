<?php

namespace Tests\Unit;

use App\Services\CampaignOrganizationMatcher;
use Tests\TestCase;

class CampaignOrganizationMatcherTest extends TestCase
{
    public function test_unrelated_name_with_acronym_inside_it_is_not_a_candidate(): void
    {
        $candidate = (object) [
            'id' => 1,
            'name' => 'PT Bank Tabungan Negara (Persero) Tbk. (BTN)',
            'website_url' => 'https://btn.co.id/',
            'website_domain' => 'btn.co.id',
        ];

        $matches = app(CampaignOrganizationMatcher::class)->candidates('PT ASABRI', 'BTN', 'https://asabri.co.id/', collect([$candidate]));

        $this->assertCount(0, $matches);
    }

    public function test_exact_name_and_domain_are_explained(): void
    {
        $candidate = (object) [
            'id' => 2,
            'name' => 'Social Security Commission',
            'website_url' => 'https://ssc.org.na/',
            'website_domain' => 'ssc.org.na',
        ];

        $matches = app(CampaignOrganizationMatcher::class)->candidates('Social Security Commission', 'SSC', 'https://www.ssc.org.na/', collect([$candidate]));

        $this->assertSame(2, $matches->first()['id']);
        $this->assertContains('Exact name', $matches->first()['reasons']);
        $this->assertContains('Same website domain', $matches->first()['reasons']);
    }

    public function test_multiple_similar_records_remain_visible_for_review(): void
    {
        $organizations = collect([
            (object) ['id' => 3, 'name' => 'National Social Security Fund', 'website_url' => null, 'website_domain' => null],
            (object) ['id' => 4, 'name' => 'National Social Security Fund', 'website_url' => null, 'website_domain' => null],
        ]);

        $matches = app(CampaignOrganizationMatcher::class)->candidates('National Social Security Fund', 'NSSF', null, $organizations);

        $this->assertSame([3, 4], $matches->pluck('id')->all());
    }
}
