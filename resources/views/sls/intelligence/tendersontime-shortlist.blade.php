@extends('sls.layouts.app')

@section('title', 'TendersOnTime Shortlist')
@section('eyebrow', '2Interact')
@section('page_title', 'Tender Shortlist')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeDesk') }}">Preview tenders</a>
    <a class="button secondary" href="{{ route('sls.intelligence.tendersOnTimeCalendar') }}">Deadline calendar</a>
@endsection

@push('head')
    <style>
        .tot-shortlist-table { width:100%; min-width:1100px; table-layout:fixed; }
        .tot-shortlist-table th, .tot-shortlist-table td { padding:8px 10px; line-height:1.25; vertical-align:middle; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .tot-shortlist-title { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:600; }
        .tot-shortlist-actions { display:flex; align-items:center; gap:8px; font-size:12px; }
        .tot-plan-state { color:var(--text-muted); }
        .tot-plan-state.active { color:var(--accent-success); font-weight:700; }
        .tot-shortlist-actions form { margin:0; }
        .tot-shortlist-command { min-height:0; padding:0; border:0; background:none; box-shadow:none; color:var(--accent-primary); font:inherit; font-weight:600; cursor:pointer; }
        .tot-shortlist-command:hover { text-decoration:underline; }
        .tot-shortlist-remove { color:var(--text-secondary); }
        .tot-shortlist-remove:hover { color:#b91c1c; text-decoration:underline; }
        .tot-shortlist-command:focus-visible { outline:2px solid var(--accent-primary); outline-offset:2px; }
    </style>
@endpush

@section('content')
    <section class="stack">
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <h2>Shortlisted opportunities</h2>
        @if ($shortlist->isEmpty())
            <p class="muted">No tenders shortlisted yet.</p>
        @else
            <div class="table-wrap">
                <table class="data-table tot-shortlist-table">
                    <colgroup>
                        <col style="width:130px"><col><col style="width:105px"><col style="width:105px"><col style="width:145px"><col style="width:92px"><col style="width:165px">
                    </colgroup>
                    <thead><tr><th>Country</th><th>Tender</th><th>Posted</th><th>Closing</th><th>Follow-up</th><th>Plan</th><th>Actions</th></tr></thead>
                    <tbody>
                        @foreach ($shortlist as $entry)
                            @php($update = $entry->countryUpdate)
                            @php($meta = json_decode(trim(\Illuminate\Support\Str::after((string) ($update?->summary ?? ''), '[TendersOnTime JSON]')), true) ?: [])
                            <tr id="tender-{{ $update?->id }}">
                                <td title="{{ $update?->country?->name ?? 'Unknown' }}">{{ $update?->country?->name ?? 'Unknown' }}</td>
                                <td>
                                    @if ($update)
                                        <a class="tot-shortlist-title" href="{{ route('sls.intelligence.updates.sourcePage', ['countryUpdate' => $update, 'return_to' => request()->getRequestUri() . '#tender-' . $update->id]) }}" title="{{ $update->title }}">{{ $update->title }}</a>
                                    @endif
                                </td>
                                <td>{{ $update?->publication_date?->toDateString() }}</td>
                                <td>{{ $meta['closing_date'] ?? 'Not provided' }}</td>
                                <td>{{ $update?->reminder_due_at?->copy()->timezone('America/Chicago')->format('Y-m-d H:i') ?? 'Not set' }}</td>
                                <td><span class="tot-plan-state {{ $entry->plan_response ? 'active' : '' }}">{{ $entry->plan_response ? 'Planning' : 'Not planned' }}</span></td>
                                <td><div class="tot-shortlist-actions">
                                    @if ($update)<a href="{{ route('sls.intelligence.updates.sourcePage', ['countryUpdate' => $update, 'return_to' => request()->getRequestUri() . '#tender-' . $update->id]) }}">Details / docs</a>@endif
                                    @if ($entry->plan_response)
                                        <a href="{{ route('sls.intelligence.tendersOnTimePlan.edit', $entry->id) }}">Edit plan</a>
                                    @else
                                        <form method="post" action="{{ route('sls.intelligence.tendersOnTimePlan.start', $entry->id) }}">
                                            @csrf
                                            <button class="tot-shortlist-command" type="submit">Plan</button>
                                        </form>
                                    @endif
                                    <form method="post" action="{{ route('sls.intelligence.tendersOnTimeShortlist.remove', $entry->id) }}">
                                        @csrf @method('DELETE')
                                        <button class="tot-shortlist-command tot-shortlist-remove" type="submit" onclick="return confirm('Remove this tender and its response plan from the shortlist?')">Remove</button>
                                    </form>
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $shortlist->links() }}
        @endif
    </section>
@endsection
