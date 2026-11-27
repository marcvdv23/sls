@extends('sls.layouts.app')

@section('title', 'TendersOnTime Shortlist')
@section('eyebrow', '2Interact')
@section('page_title', 'Tender Shortlist')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.intelligence.crawlerSettings') }}#crawler-settings-tendersontime">Preview tenders</a>
@endsection

@section('content')
    <section class="panel stack">
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <h2>Shortlisted opportunities</h2>
        @if ($shortlist->isEmpty())
            <p class="muted">No tenders shortlisted yet.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Country</th><th>Tender</th><th>Posted</th><th>Closing</th><th>Follow-up</th><th>Actions</th></tr></thead>
                    <tbody>
                        @foreach ($shortlist as $entry)
                            @php($update = $entry->countryUpdate)
                            @php($meta = json_decode(trim(\Illuminate\Support\Str::after((string) ($update?->summary ?? ''), '[TendersOnTime JSON]')), true) ?: [])
                            <tr>
                                <td>{{ $update?->country?->name ?? 'Unknown' }}</td>
                                <td>{{ $update?->title }}</td>
                                <td>{{ $update?->publication_date?->toDateString() }}</td>
                                <td>{{ $meta['closing_date'] ?? 'Not provided' }}</td>
                                <td>{{ $update?->reminder_due_at?->copy()->timezone('America/Chicago')->format('Y-m-d H:i') ?? 'Not set' }}</td>
                                <td>
                                    @if ($update)<a href="{{ route('sls.intelligence.updates.sourcePage', $update) }}">Open details</a>@endif
                                    <form method="post" action="{{ route('sls.intelligence.tendersOnTimeShortlist.remove', $entry->id) }}" style="display:inline;">
                                        @csrf @method('DELETE')
                                        <button class="button secondary" type="submit" onclick="return confirm('Remove this tender from the shortlist?')">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $shortlist->links() }}
        @endif
    </section>
@endsection
