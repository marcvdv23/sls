@extends('sls.layouts.app')

@section('title', 'Plan Tender Response')
@section('eyebrow', 'TendersOnTime')
@section('page_title', 'Plan Response')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">Shortlist</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeCalendar') }}">Deadline calendar</a>
@endsection

@push('head')
    <style>
        .tot-plan { max-width:760px; display:grid; gap:20px; }
        .tot-plan h2 { font-size:18px; line-height:1.35; overflow-wrap:anywhere; }
        .tot-plan-grid { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:14px; }
        .tot-plan-field { display:grid; gap:6px; font-weight:700; color:var(--text-secondary); }
        .tot-plan-field input { width:100%; min-width:0; }
        .tot-plan-actions { display:flex; flex-wrap:wrap; align-items:center; gap:14px; }
        @media (max-width:640px) { .tot-plan-grid { grid-template-columns:1fr; } }
    </style>
@endpush

@section('content')
    @php($update = $entry->countryUpdate)
    @php($timezone = $entry->deadline_timezone ?: 'UTC')
    @php($meta = json_decode(trim(\Illuminate\Support\Str::after((string) ($update?->summary ?? ''), '[TendersOnTime JSON]')), true) ?: [])
    <div class="tot-plan">
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p role="alert" style="color:var(--accent-danger);">{{ $errors->first() }}</p> @endif
        <header>
            <p class="eyebrow">{{ $update?->country?->name ?? 'Unknown country' }}</p>
            <h2>{{ $update?->title }}</h2>
            @if (filled($entry->purchaser_name_override ?: ($meta['purchaser_name'] ?? null))) <p class="muted">{{ $entry->purchaser_name_override ?: $meta['purchaser_name'] }}</p> @endif
            @if (filled($meta['closing_date'] ?? null)) <p class="muted">API closing date: {{ $meta['closing_date'] }}</p> @endif
            @if ($update) <a href="{{ route('sls.intelligence.updates.sourcePage', $update) }}">Tender details</a> @endif
        </header>

        <form method="post" action="{{ route('sls.intelligence.tendersOnTimePlan.update', $entry->id) }}" class="stack">
            @csrf @method('PUT')
            <div class="tot-plan-grid">
                <label class="tot-plan-field">Questions deadline
                    <input type="datetime-local" name="questions_deadline_at" value="{{ old('questions_deadline_at', $entry->questions_deadline_at?->copy()->timezone($timezone)->format('Y-m-d\TH:i')) }}">
                </label>
                <label class="tot-plan-field">Response deadline
                    <input type="datetime-local" name="response_deadline_at" value="{{ old('response_deadline_at', $entry->response_deadline_at?->copy()->timezone($timezone)->format('Y-m-d\TH:i')) }}">
                </label>
            </div>
            <label class="tot-plan-field">Tender deadline timezone
                <input name="deadline_timezone" list="tender-timezones" value="{{ old('deadline_timezone', $entry->plan_response ? $timezone : '') }}" placeholder="e.g. Africa/Harare" autocomplete="off">
            </label>
            <small class="muted">Choose the timezone stated in the tender when entering a deadline.</small>
            <datalist id="tender-timezones">
                @foreach ($timezones as $timezoneOption)<option value="{{ $timezoneOption }}"></option>@endforeach
            </datalist>
            <div class="tot-plan-actions">
                <button type="submit">Save plan</button>
                <span class="muted">Deadlines can be added later.</span>
            </div>
        </form>

        @if ($entry->plan_response)
            <form method="post" action="{{ route('sls.intelligence.tendersOnTimePlan.destroy', $entry->id) }}">
                @csrf @method('DELETE')
                <button type="submit" class="button secondary" onclick="return confirm('Stop planning this response and clear its deadlines?')">Stop planning</button>
            </form>
        @endif
    </div>
@endsection
