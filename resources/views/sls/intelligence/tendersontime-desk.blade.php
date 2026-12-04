@extends('sls.layouts.app')

@section('title', 'TendersOnTime')
@section('eyebrow', 'News & Tenders')
@section('page_title', 'TendersOnTime')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.review', ['focus' => 'all', 'region' => 'all', 'retrieved' => 'current', 'type' => 'tenders']) }}">News & Tenders</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">Shortlist ({{ number_format($shortlistCount) }})</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeCalendar') }}">Deadline calendar</a>
@endsection

@push('head')
    <style>
        .tot-desk { display:grid; gap:18px; }
        .tot-desk .preview-form { display:flex; flex-wrap:wrap; align-items:end; gap:10px; }
        .tot-desk .preview-form label { display:grid; gap:5px; font-weight:700; color:var(--text-secondary); }
        .tot-desk .preview-form input { min-width:180px; }
        .tot-desk-table { width:100%; min-width:720px; table-layout:fixed; }
        .tot-desk-table th, .tot-desk-table td { padding:8px 10px; line-height:1.25; vertical-align:middle; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .tot-desk-title { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:600; }
    </style>
@endpush

@section('content')
    <div class="tot-desk">
        @if ($errors->any()) <p role="alert" style="color:#b91c1c;">{{ $errors->first() }}</p> @endif
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif

        <section class="panel stack">
            <div>
                <p class="eyebrow">Posting date</p>
                <h2>Review tender feed</h2>
            </div>
            <form method="post" action="{{ route('sls.intelligence.tendersOnTimePreview') }}" class="preview-form">
                @csrf
                <label for="tendersontime-preview-date">Date
                    <input id="tendersontime-preview-date" type="date" name="date" value="{{ old('date', now()->subDay()->toDateString()) }}" required>
                </label>
                <button type="submit">Preview tenders</button>
            </form>
            <p class="muted">Each preview uses one TendersOnTime API call. Nothing is saved until you select and shortlist tenders.</p>
        </section>

        <section class="panel stack">
            <div>
                <p class="eyebrow">Email alerts</p>
                <h2>Quick review from TendersOnTime files</h2>
            </div>
            <form method="post" action="{{ route('sls.intelligence.tendersOnTimeEmailAlert.upload') }}" enctype="multipart/form-data" class="preview-form">
                @csrf
                <label for="tendersontime-alert-files">Excel alerts
                    <input id="tendersontime-alert-files" type="file" name="files[]" accept=".xlsx" multiple required>
                </label>
                <button type="submit">Review files</button>
            </form>
            <p class="muted">Up to 10 files. Russia, India, China, Ecuador, previously reviewed IDs, and tenders already in SLS are skipped. Only your shortlist is retained.</p>
        </section>

        <section class="stack">
            <div class="actions" style="justify-content:space-between;">
                <h2>Recently shortlisted</h2>
                <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">View all {{ number_format($shortlistCount) }}</a>
            </div>
            @if ($recentShortlist->isEmpty())
                <p class="muted">No tenders shortlisted yet.</p>
            @else
                <div class="table-wrap">
                    <table class="data-table tot-desk-table">
                        <colgroup><col style="width:130px"><col><col style="width:110px"><col style="width:80px"></colgroup>
                        <thead><tr><th>Country</th><th>Tender</th><th>Posted</th><th>Details</th></tr></thead>
                        <tbody>
                            @foreach ($recentShortlist as $entry)
                                @php($update = $entry->countryUpdate)
                                <tr id="tender-{{ $update?->id }}">
                                    <td title="{{ $update?->country?->name ?? 'Unknown' }}">{{ $update?->country?->name ?? 'Unknown' }}</td>
                                    <td>@if ($update)<a class="tot-desk-title" href="{{ route('sls.intelligence.updates.sourcePage', ['countryUpdate' => $update, 'return_to' => request()->getRequestUri() . '#tender-' . $update->id]) }}" title="{{ $update->title }}">{{ $update->title }}</a>@endif</td>
                                    <td>{{ $update?->publication_date?->toDateString() }}</td>
                                    <td>@if ($update)<a href="{{ route('sls.intelligence.updates.sourcePage', ['countryUpdate' => $update, 'return_to' => request()->getRequestUri() . '#tender-' . $update->id]) }}">Details</a>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
