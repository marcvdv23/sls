@extends('sls.layouts.app')

@section('title', 'TendersOnTime Preview')
@section('eyebrow', '2Interact')
@section('page_title', 'TendersOnTime Preview')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.crawlerSettings') }}#crawler-settings-tendersontime">Crawler Settings</a>
@endsection

@push('head')
    <style>
        .tot-preview { display: grid; gap: 18px; }
        .tot-preview-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
        .tot-preview-stat { border-top: 1px solid var(--border-subtle); padding-top: 10px; }
        .tot-preview-stat strong { display: block; font-size: 22px; }
        .tot-preview-stat span { color: var(--text-secondary); font-size: 13px; }
        .tot-preview table { width: 100%; }
        .tot-preview td { vertical-align: top; }
        .tot-preview td:first-child { white-space: nowrap; }
        .tot-preview td a { overflow-wrap: anywhere; }
        .tot-preview-rejections { display: grid; gap: 12px; }
        .tot-preview-rejections ul { margin: 4px 0 0; padding-left: 20px; }
        @media (max-width: 700px) { .tot-preview td:first-child { white-space: normal; } }
    </style>
@endpush

@section('content')
    <div class="tot-preview">
        <section class="panel stack">
            <div>
                <p class="eyebrow">Posting date {{ $result['posting_date'] }}</p>
                <h2>Import preview</h2>
                <p class="muted">No records were saved. Excluded countries: {{ ($result['excluded_country_isos'] ?? []) === [] ? 'none' : implode(', ', $result['excluded_country_isos']) }}.</p>
            </div>

            @if ($result['feed_incomplete'] ?? false)
                <p role="alert" style="color:#b91c1c;">The API reported more records than it returned. Check the subscription response limit with TendersOnTime.</p>
            @endif

            <div class="tot-preview-stats">
                <div class="tot-preview-stat"><strong>{{ number_format($result['total_found']) }}</strong><span>reported by API</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_parsed']) }}</strong><span>records received</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_found']) }}</strong><span>eligible to store</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_invalid']) }}</strong><span>invalid title or URL</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_missing_country']) }}</strong><span>missing country code</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_excluded_country']) }}</strong><span>excluded by country</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_unmatched']) }}</strong><span>no subject match</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_out_of_scope']) }}</strong><span>out-of-scope goods or facilities</span></div>
            </div>
        </section>

        <section class="panel stack">
            <h2>Eligible tenders</h2>
            @if ($result['items_found'] > 0)
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Country</th><th>Tender</th><th>Matched terms</th></tr></thead>
                        <tbody>
                            @foreach (array_slice($result['items'], 0, 50) as $item)
                                <tr>
                                    <td>{{ $item['country_iso'] }}</td>
                                    <td><a href="{{ $item['source_url'] }}" target="_blank" rel="noopener noreferrer">{{ $item['title'] }}</a></td>
                                    <td>{{ implode(', ', $item['matched_keywords']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($result['items_found'] > 50)
                    <p class="muted">Showing the first 50 of {{ number_format($result['items_found']) }} eligible tenders.</p>
                @endif
            @else
                <p class="muted">No tenders passed the current checks for this date.</p>
            @endif
        </section>

        <section class="panel stack">
            <h2>Skipped examples</h2>
            <div class="tot-preview-rejections">
                @foreach (($result['rejection_examples'] ?? []) as $reason => $titles)
                    @continue($titles === [])
                    <div>
                        <strong>{{ ucfirst(str_replace('_', ' ', $reason)) }}</strong>
                        <ul>
                            @foreach ($titles as $title)
                                <li>{{ $title }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
@endsection
