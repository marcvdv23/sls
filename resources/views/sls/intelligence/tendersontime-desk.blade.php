@extends('sls.layouts.app')

@section('title', 'TendersOnTime')
@section('eyebrow', 'News & Tenders')
@section('page_title', 'TendersOnTime')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.review', ['focus' => 'all', 'region' => 'all', 'retrieved' => 'current', 'type' => 'tenders']) }}">News & Tenders</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">Shortlist ({{ number_format($shortlistCount) }})</a>
@endsection

@push('head')
    <style>
        .tot-desk { display:grid; gap:18px; }
        .tot-desk .preview-form { display:flex; flex-wrap:wrap; align-items:end; gap:10px; }
        .tot-desk .preview-form label { display:grid; gap:5px; font-weight:700; color:var(--text-secondary); }
        .tot-desk .preview-form input { min-width:180px; }
        .tot-desk td { vertical-align:top; }
        .tot-desk td:first-child { white-space:nowrap; }
        .tot-desk td:nth-child(2) { min-width:240px; }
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
            <div class="actions" style="justify-content:space-between;">
                <h2>Recently shortlisted</h2>
                <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">View all {{ number_format($shortlistCount) }}</a>
            </div>
            @if ($recentShortlist->isEmpty())
                <p class="muted">No tenders shortlisted yet.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Country</th><th>Tender</th><th>Posted</th><th>Details</th></tr></thead>
                        <tbody>
                            @foreach ($recentShortlist as $entry)
                                @php($update = $entry->countryUpdate)
                                <tr>
                                    <td>{{ $update?->country?->name ?? 'Unknown' }}</td>
                                    <td>{{ $update?->title }}</td>
                                    <td>{{ $update?->publication_date?->toDateString() }}</td>
                                    <td>@if ($update)<a href="{{ route('sls.intelligence.updates.sourcePage', $update) }}">Open details</a>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
