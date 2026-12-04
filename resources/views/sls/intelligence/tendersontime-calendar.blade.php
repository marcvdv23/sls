@extends('sls.layouts.app')

@section('title', 'Tender Deadline Calendar')
@section('eyebrow', 'TendersOnTime')
@section('page_title', 'Response Calendar')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeShortlist') }}">Shortlist</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeDesk') }}">TendersOnTime desk</a>
@endsection

@push('head')
    <style>
        .tot-calendar { display:grid; gap:24px; }
        .tot-calendar-heading { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; }
        .tot-calendar-nav { display:flex; align-items:center; gap:8px; }
        .tot-calendar-table { width:100%; min-width:840px; table-layout:fixed; border-collapse:collapse; }
        .tot-calendar-table th { padding:9px; text-align:left; font-size:12px; color:var(--text-secondary); border-bottom:1px solid var(--border-visible); }
        .tot-calendar-table td { width:14.285%; height:112px; padding:7px; border:1px solid var(--border-subtle); vertical-align:top; }
        .tot-calendar-table td.outside { background:var(--bg-tertiary); color:var(--text-muted); }
        .tot-calendar-table td.today .day-number { color:var(--accent-primary); font-weight:900; }
        .tot-calendar-event { display:block; margin-top:5px; padding-left:5px; border-left:2px solid var(--accent-warning); color:var(--text-primary); font-size:11px; line-height:1.3; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .tot-calendar-event.response { border-color:var(--accent-primary); }
        .tot-calendar-list { display:grid; gap:0; }
        .tot-calendar-list a { overflow-wrap:anywhere; }
        .tot-calendar-list-row { display:grid; grid-template-columns:155px 90px minmax(0, 1fr); gap:10px; align-items:start; padding:8px 0; border-bottom:1px solid var(--border-subtle); }
        @media (max-width:640px) { .tot-calendar-list-row { grid-template-columns:1fr; gap:2px; } }
    </style>
@endpush

@section('content')
    <div class="tot-calendar">
        <section class="stack">
            <div class="tot-calendar-heading">
                <h2>{{ $month->format('F Y') }}</h2>
                <nav class="tot-calendar-nav" aria-label="Calendar month">
                    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeCalendar', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" aria-label="Previous month">&lsaquo;</a>
                    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeCalendar') }}">Today</a>
                    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeCalendar', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" aria-label="Next month">&rsaquo;</a>
                </nav>
            </div>
            <div class="table-wrap">
                <table class="tot-calendar-table">
                    <thead><tr><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th><th>Sun</th></tr></thead>
                    <tbody>
                        @foreach ($weeks as $week)
                            <tr>
                                @foreach ($week as $day)
                                    @php($dayEvents = $eventsByDate->get($day->toDateString(), collect()))
                                    <td class="{{ $day->format('Y-m') !== $month->format('Y-m') ? 'outside' : '' }} {{ $day->toDateString() === now('America/Chicago')->toDateString() ? 'today' : '' }}">
                                        <span class="day-number">{{ $day->day }}</span>
                                        @foreach ($dayEvents as $event)
                                            <a class="tot-calendar-event {{ $event['kind'] }}" href="{{ route('sls.intelligence.tendersOnTimePlan.edit', $event['entry']->id) }}" title="{{ ucfirst($event['kind']) }}: {{ $event['entry']->countryUpdate?->title }} ({{ $event['timezone'] }})">
                                                {{ $event['kind'] === 'questions' ? 'Q' : 'R' }} {{ $event['time'] }} {{ \Illuminate\Support\Str::afterLast($event['timezone'], '/') }} {{ $event['entry']->countryUpdate?->title }}
                                            </a>
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="stack">
            <h2>Upcoming deadlines</h2>
            @forelse ($upcoming as $event)
                <div class="tot-calendar-list-row">
                    <strong>{{ $event['date'] }} {{ $event['time'] }}</strong>
                    <span>{{ ucfirst($event['kind']) }}</span>
                    <a href="{{ route('sls.intelligence.tendersOnTimePlan.edit', $event['entry']->id) }}">{{ $event['entry']->countryUpdate?->title }} ({{ $event['timezone'] }})</a>
                </div>
            @empty
                <p class="muted">No upcoming deadlines recorded.</p>
            @endforelse
        </section>

        @if ($withoutDates->isNotEmpty())
            <section class="stack">
                <h2>Planning without dates</h2>
                <div class="tot-calendar-list">
                    @foreach ($withoutDates as $entry)
                        <div class="tot-calendar-list-row">
                            <span>{{ $entry->countryUpdate?->country?->name }}</span>
                            <span>Not set</span>
                            <a href="{{ route('sls.intelligence.tendersOnTimePlan.edit', $entry->id) }}">{{ $entry->countryUpdate?->title }}</a>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
