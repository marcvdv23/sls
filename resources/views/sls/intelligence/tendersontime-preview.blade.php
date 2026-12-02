@extends('sls.layouts.app')

@section('title', 'TendersOnTime Preview')
@section('eyebrow', '2Interact')
@section('page_title', 'TendersOnTime Preview')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeDesk') }}">TendersOnTime desk</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">Existing shortlist</a>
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
        .tot-preview details { min-width: 0; }
        .tot-preview details summary { cursor: pointer; font-weight: 700; }
        .tot-preview .tender-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 8px; margin: 10px 0; }
        .tot-preview .tender-meta span { display: block; color: var(--text-secondary); font-size: 12px; }
        .tot-preview .tender-docs { display: flex; flex-wrap: wrap; gap: 12px; }
        .tot-preview-savebar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 10px 0; background: var(--bg-secondary); border-bottom: 1px solid var(--border-subtle); }
        .tot-preview-savebar [role="alert"] { color: #b91c1c; }
        @media (max-width: 700px) { .tot-preview td:first-child { white-space: normal; } }
    </style>
@endpush

@section('content')
    <div class="tot-preview">
        @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <section class="panel stack">
            <div>
                <p class="eyebrow">Posting date {{ $result['posting_date'] }}</p>
                <h2>Tender preview</h2>
                <p class="muted">No records were saved. Select tenders below to add them to the shortlist. This preview expires in two hours. Excluded countries: {{ ($result['excluded_country_isos'] ?? []) === [] ? 'none' : implode(', ', $result['excluded_country_isos']) }}.</p>
            </div>

            @if ($result['feed_incomplete'] ?? false)
                <p role="alert" style="color:#b91c1c;">The API reported more records than it returned. Check the subscription response limit with TendersOnTime.</p>
            @endif

            <div class="tot-preview-stats">
                <div class="tot-preview-stat"><strong>{{ number_format($result['total_found']) }}</strong><span>reported by API</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_parsed']) }}</strong><span>records received</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_found']) }}</strong><span>eligible for shortlist</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_invalid']) }}</strong><span>invalid title or URL</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_missing_country']) }}</strong><span>missing country code</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_excluded_country']) }}</strong><span>excluded by country</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_unmatched']) }}</strong><span>no subject match</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_out_of_scope']) }}</strong><span>out-of-scope goods or facilities</span></div>
                <div class="tot-preview-stat"><strong>{{ number_format($result['items_no_product_scope'] ?? 0) }}</strong><span>no software, systems, or consulting scope</span></div>
            </div>
        </section>

        <section class="panel stack">
            <h2>Eligible tenders</h2>
            @if ($result['items_found'] > 0)
                <form id="tendersontime-shortlist-form" method="post" action="{{ route('sls.intelligence.tendersOnTimeShortlist.store') }}">
                    @csrf
                    <input type="hidden" name="preview_token" value="{{ $previewToken }}">
                    <div class="tot-preview-savebar">
                        <button type="submit">Save selected to shortlist</button>
                        <strong id="tendersontime-selected-count">0 selected</strong>
                        @if ($errors->any()) <span role="alert">{{ $errors->first() }}</span> @endif
                    </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Select</th><th>Country</th><th>Tender details</th><th>Matched terms</th></tr></thead>
                        <tbody>
                            @foreach ($result['items'] as $item)
                                <tr>
                                    <td><input type="checkbox" name="selected[]" value="{{ $loop->index }}" aria-label="Shortlist {{ $item['title'] }}" @checked(in_array((string) $loop->index, array_map('strval', old('selected', [])), true))></td>
                                    <td>{{ $item['country_iso'] }}@if ($item['country_override'] ?? false)<br><small>Country override</small>@endif</td>
                                    <td>
                                        <details>
                                            <summary>{{ $item['title'] }}</summary>
                                            @if (filled($item['description'] ?? null)) <p>{{ $item['description'] }}</p> @endif
                                            @php($meta = $item['metadata'] ?? [])
                                            <div class="tender-meta">
                                                @foreach (['Notice' => 'notice_number', 'Posted' => 'posting_date', 'Closes' => 'closing_date', 'Buyer' => 'purchaser_name', 'Buyer email' => 'purchaser_email', 'Buyer website' => 'purchaser_website', 'Value' => 'tender_value', 'Currency' => 'currency', 'Financier' => 'financier', 'Bidding type' => 'bidding_type', 'CPV' => 'cpv'] as $label => $key)
                                                    @if (filled($meta[$key] ?? null)) <div><span>{{ $label }}</span>{{ $meta[$key] }}</div> @endif
                                                @endforeach
                                            </div>
                                            <div class="tender-docs">
                                                @if (filled($item['source_url'] ?? null)) <a href="{{ $item['source_url'] }}" target="_blank" rel="noopener noreferrer">Open source</a> @endif
                                                @foreach (($meta['additional_documents'] ?? []) as $document)
                                                    <a href="{{ $document }}" target="_blank" rel="noopener noreferrer">Document {{ $loop->iteration }}</a>
                                                @endforeach
                                            </div>
                                            @if (is_array($item['raw_api_record'] ?? null))
                                                <details style="margin-top:10px;">
                                                    <summary>All API fields</summary>
                                                    <dl>
                                                        @foreach ($item['raw_api_record'] as $field => $value)
                                                            <dt>{{ str_replace('_', ' ', (string) $field) }}</dt>
                                                            <dd>{{ is_scalar($value) || $value === null ? $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</dd>
                                                        @endforeach
                                                    </dl>
                                                </details>
                                            @endif
                                        </details>
                                    </td>
                                    <td>{{ implode(', ', $item['matched_keywords']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                </form>
            @else
                <p class="muted">No tenders passed the current checks for this date.</p>
            @endif
        </section>

        @if (($result['excluded_items'] ?? []) !== [])
            <section class="panel stack">
                <div>
                    <h2>Relevant tenders from excluded countries</h2>
                    <p class="muted">These pass the subject checks but are excluded by country. Moving one to the preview does not save it or change the country exclusion.</p>
                </div>
                <label for="tendersontime-excluded-search">Find a tender</label>
                <input id="tendersontime-excluded-search" type="search" placeholder="Search title or country">
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Country</th><th>Tender details</th><th>Matched terms</th><th>Action</th></tr></thead>
                        <tbody>
                            @foreach ($result['excluded_items'] as $item)
                                <tr data-excluded-row>
                                    <td>{{ $item['country_iso'] }}</td>
                                    <td>
                                        <details>
                                            <summary>{{ $item['title'] }}</summary>
                                            @if (filled($item['description'] ?? null)) <p>{{ $item['description'] }}</p> @endif
                                            @if (filled($item['source_url'] ?? null)) <a href="{{ $item['source_url'] }}" target="_blank" rel="noopener noreferrer">Open source</a> @endif
                                        </details>
                                    </td>
                                    <td>{{ implode(', ', $item['matched_keywords']) }}</td>
                                    <td>
                                        <form method="post" action="{{ route('sls.intelligence.tendersOnTimePreview.includeExcluded', $previewToken) }}">
                                            @csrf
                                            <input type="hidden" name="excluded_index" value="{{ $loop->index }}">
                                            <input type="hidden" name="candidate_id" value="{{ hash('sha256', $item['country_iso'] . '|' . $item['external_id'] . '|' . $item['source_url']) }}">
                                            <button type="submit" class="button secondary">Move to preview</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="panel stack">
            <h2>Skipped examples</h2>
            <div class="tot-preview-rejections">
                @foreach (($result['rejection_examples'] ?? []) as $reason => $titles)
                    @continue($reason === 'excluded_country')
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

@push('scripts')
    <script>
        const shortlistForm = document.getElementById('tendersontime-shortlist-form');
        const selectedCount = document.getElementById('tendersontime-selected-count');
        const updateSelectedCount = () => {
            if (shortlistForm && selectedCount) {
                selectedCount.textContent = `${shortlistForm.querySelectorAll('input[name="selected[]"]:checked').length} selected`;
            }
        };
        shortlistForm?.addEventListener('change', updateSelectedCount);
        updateSelectedCount();

        const excludedSearch = document.getElementById('tendersontime-excluded-search');
        excludedSearch?.addEventListener('input', () => {
            const query = excludedSearch.value.trim().toLowerCase();
            document.querySelectorAll('[data-excluded-row]').forEach((row) => {
                row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
            });
        });
    </script>
@endpush
