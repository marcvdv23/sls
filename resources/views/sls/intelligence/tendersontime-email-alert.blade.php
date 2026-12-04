@extends('sls.layouts.app')

@section('title', 'TendersOnTime Email Alerts')
@section('eyebrow', '2Interact')
@section('page_title', 'Email Alert Review')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeDesk') }}">TendersOnTime desk</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">Shortlist</a>
@endsection

@push('head')
    <style>
        .tot-alert-review { display:grid; gap:14px; }
        .tot-alert-review table { width:100%; table-layout:fixed; }
        .tot-alert-review th, .tot-alert-review td { padding:7px 9px; vertical-align:top; }
        .tot-alert-review .alert-title { display:block; max-width:100%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:700; }
        .tot-alert-review .alert-detail { margin-top:5px; white-space:normal; overflow-wrap:anywhere; }
        .tot-alert-review .alert-counts { display:flex; flex-wrap:wrap; gap:16px; color:var(--text-secondary); }
        .tot-alert-review .alert-actions { display:flex; flex-wrap:wrap; align-items:center; gap:12px; position:sticky; top:0; z-index:3; padding:9px 0; background:var(--bg-secondary); }
        @media (max-width:700px) { .tot-alert-review table { min-width:660px; } }
    </style>
@endpush

@section('content')
    <div class="tot-alert-review">
        @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
        <div class="alert-counts">
            <span><strong>{{ count($result['items']) }}</strong> to review</span>
            <span>{{ $result['counts']['received'] }} received</span>
            <span>{{ $result['counts']['already_reviewed'] }} already reviewed or stored</span>
            <span>{{ $result['counts']['excluded_country'] }} excluded by country</span>
            <span>{{ $result['counts']['duplicate_in_files'] }} repeated across files</span>
            <span>{{ $result['counts']['invalid'] }} incomplete or unknown country</span>
        </div>
        <p class="muted">Select only relevant opportunities. Saving or discarding closes this review and retains identifiers, not the unselected tender details.</p>
        <form method="post" action="{{ route('sls.intelligence.tendersOnTimeEmailAlert.finish', $token) }}">
            @csrf
            <div class="alert-actions">
                <button type="submit">Save selected to shortlist</button>
                <strong id="alert-selected-count">0 selected</strong>
                <button type="submit" class="button secondary" onclick="document.querySelectorAll('input[name=&quot;selected[]&quot;]').forEach((input) => input.checked = false)">Discard remaining</button>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <colgroup><col style="width:65px"><col style="width:95px"><col style="width:110px"><col><col style="width:120px"></colgroup>
                    <thead><tr><th>Select</th><th>Country</th><th>Posted</th><th>Tender</th><th>Closes</th></tr></thead>
                    <tbody>
                        @forelse ($result['items'] as $item)
                            <tr>
                                <td><input type="checkbox" name="selected[]" value="{{ $loop->index }}" aria-label="Shortlist {{ $item['title'] }}"></td>
                                <td>{{ $item['country_iso'] }}</td>
                                <td>{{ $item['publication_date'] }}</td>
                                <td>
                                    <details>
                                        <summary class="alert-title" title="{{ $item['title'] }}">{{ $item['title'] }}</summary>
                                        <div class="alert-detail">
                                            @if (filled($item['description'])) <p>{{ $item['description'] }}</p> @endif
                                            <p><strong>Purchaser:</strong> {{ $item['metadata']['purchaser_name'] ?: 'Not supplied' }}
                                                @if ($item['matched_keywords'] !== []) · <strong>Terms:</strong> {{ implode(', ', $item['matched_keywords']) }} @endif</p>
                                            @if ($item['source_url']) <a href="{{ $item['source_url'] }}" target="_blank" rel="noopener noreferrer">Tender notice</a> @endif
                                            @foreach ($item['metadata']['additional_documents'] as $document)
                                                <a href="{{ $document }}" target="_blank" rel="noopener noreferrer">Document {{ $loop->iteration }}</a>
                                            @endforeach
                                        </div>
                                    </details>
                                </td>
                                <td>{{ $item['metadata']['closing_date'] ?: 'Not supplied' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No new tenders to review in these files.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        const alertSelections = document.querySelectorAll('input[name="selected[]"]');
        const alertSelectedCount = document.getElementById('alert-selected-count');
        function updateAlertSelectedCount() {
            alertSelectedCount.textContent = `${document.querySelectorAll('input[name="selected[]"]:checked').length} selected`;
        }
        alertSelections.forEach((input) => input.addEventListener('change', updateAlertSelectedCount));
    </script>
@endpush
