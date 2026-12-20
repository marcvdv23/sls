@extends('sls.layouts.app')

@section('title', 'Campaign Organization Matches - 1G-SLS')
@section('eyebrow', '1G-SLS')
@section('page_title', 'Campaign Organization Matches')

@section('topbar_actions')
    <a class="button secondary" href="{{ route('sls.organizations.index') }}">Organization directory</a>
@endsection

@push('head')
<style>
    .match-page { display:grid; gap:16px; }
    .match-toolbar { display:flex; align-items:end; flex-wrap:wrap; gap:12px; }
    .match-toolbar form { display:flex; align-items:end; gap:8px; flex-wrap:wrap; }
    .match-toolbar label, .match-action label { display:grid; gap:4px; font-size:12px; font-weight:700; color:var(--text-secondary); }
    .match-toolbar input[type=file] { max-width:280px; }
    .match-tabs { display:flex; gap:18px; border-bottom:1px solid var(--border-subtle); overflow:auto; }
    .match-tabs a { display:inline-block; padding:8px 0; white-space:nowrap; text-decoration:none; }
    .match-tabs a.active { color:var(--accent-primary); border-bottom:2px solid currentColor; font-weight:700; }
    .match-list { display:grid; }
    .match-row { display:grid; grid-template-columns:minmax(230px, 1fr) minmax(390px, 2fr); gap:18px; padding:14px 0; border-bottom:1px solid var(--border-subtle); }
    .match-row h2 { font-size:16px; margin:0 0 4px; }
    .match-row p { margin:3px 0; }
    .match-muted { font-size:12px; color:var(--text-secondary); }
    .match-candidates { display:grid; gap:6px; min-width:0; }
    .match-candidate { display:grid; grid-template-columns:minmax(0, 1fr) auto; gap:10px; align-items:center; padding:5px 0; }
    .match-candidate + .match-candidate { border-top:1px solid var(--border-subtle); }
    .match-candidate strong, .match-candidate .match-muted { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .match-actions { display:flex; gap:5px; }
    .match-actions .button, .match-action .button { padding:5px 9px; min-height:30px; font-size:12px; }
    .match-action { display:flex; gap:8px; flex-wrap:wrap; align-items:end; margin-top:8px; }
    .match-action select { max-width:220px; min-height:32px; }
    .match-action input[type=checkbox] { width:16px; height:16px; }
    .match-page .status { padding:9px 12px; border-left:3px solid var(--accent-primary); }
    @media (max-width:900px) { .match-row { grid-template-columns:1fr; gap:7px; } }
</style>
@endpush

@section('content')
<div class="match-page">
    @if (session('status')) <p class="status">{{ session('status') }}</p> @endif
    @if ($errors->any()) <p class="status" role="alert">{{ $errors->first() }}</p> @endif

    <div class="match-toolbar">
        <form method="get" action="{{ route('sls.organizations.campaignReview.index') }}">
            <label>Find organization
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Name or country">
            </label>
            <input type="hidden" name="status" value="{{ $status }}">
            <button class="button secondary" type="submit">Search</button>
        </form>
        <form method="post" action="{{ route('sls.organizations.campaignReview.import') }}" enctype="multipart/form-data">
            @csrf
            <label>Contacts and heads CSV
                <input type="file" name="file" accept=".csv,text/csv" required>
            </label>
            <button class="button secondary" type="submit">Search SLS matches</button>
        </form>
    </div>

    <nav class="match-tabs" aria-label="Review status">
        @foreach (['needs_review' => 'Needs review', 'matched' => 'Matched', 'missing' => 'No similar record', 'all' => 'All'] as $key => $label)
            <a class="{{ $status === $key ? 'active' : '' }}" href="{{ route('sls.organizations.campaignReview.index', ['status' => $key, 'q' => request('q')]) }}">{{ $label }} @if ($key !== 'all') ({{ $counts[$key] ?? 0 }}) @endif</a>
        @endforeach
    </nav>

    @if ($reviews->isEmpty())
        <p class="match-muted">No organizations in this view.</p>
    @else
        <div class="match-list">
            @foreach ($reviews as $review)
                @php
                    $options = collect($review->candidate_ids ?: [])->reject(fn ($id) => in_array($id, $review->rejected_ids ?: []))->map(fn ($id) => $candidates->get($id))->filter()->values();
                @endphp
                <article class="match-row" id="review-{{ $review->id }}">
                    <div>
                        <h2>{{ $review->organization_name }}</h2>
                        <p>{{ $review->country }} @if ($review->country_iso) ({{ $review->country_iso }}) @endif @if ($review->acronym) · {{ $review->acronym }} @endif</p>
                        <p class="match-muted">{{ $review->organization_type }} @if ($review->website_url) · <a href="{{ $review->website_url }}" target="_blank" rel="noopener noreferrer">Official website</a> @endif</p>
                        @if ($review->head_name || $review->general_email)
                            <p class="match-muted">{{ $review->head_name }} @if ($review->head_title) · {{ $review->head_title }} @endif @if ($review->general_email) · {{ $review->general_email }} @endif</p>
                        @endif
                        <p class="match-muted">{{ $review->match_reason }}</p>
                    </div>
                    <div class="match-candidates">
                        @forelse ($options as $candidate)
                            <div class="match-candidate">
                                <div>
                                    <strong><a href="{{ route('sls.organizations.show', $candidate) }}" target="_blank" rel="noopener noreferrer">#{{ $candidate->id }} {{ $candidate->name }}</a></strong>
                                    <span class="match-muted">{{ implode(', ', ($review->candidate_evidence ?: [])[$candidate->id] ?? []) }} · {{ $candidate->organization_subcategory ?: 'Unclassified' }} · {{ $candidate->website_domain ?: 'No website' }} · {{ $candidate->contacts_count }} contacts · {{ $candidate->activities_count + $candidate->tasks_count + $candidate->communications_count }} CRM activities</span>
                                </div>
                                @if ($review->status === 'needs_review')
                                    <div class="match-actions">
                                        <form method="post" action="{{ route('sls.organizations.campaignReview.accept', $review) }}">
                                            @csrf <input type="hidden" name="organization_id" value="{{ $candidate->id }}">
                                            <button class="button" type="submit">Confirm + save head</button>
                                        </form>
                                        <form method="post" action="{{ route('sls.organizations.campaignReview.reject', $review) }}">
                                            @csrf <input type="hidden" name="organization_id" value="{{ $candidate->id }}">
                                            <button class="button secondary" type="submit">Not the same</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @empty
                            <p class="match-muted">No active candidates remain.</p>
                        @endforelse
                        @if ($review->status === 'needs_review' && $options->count() > 1)
                            <form class="match-action" method="post" action="{{ route('sls.organizations.campaignReview.merge', $review) }}" onsubmit="return confirm('Merge these two SLS records? Linked contacts, tenders, tasks and activity will move to the kept record. This cannot be undone here.');">
                                @csrf
                                <label>Keep record
                                    <select name="target_id" required><option value="">Select</option>@foreach ($options as $candidate)<option value="{{ $candidate->id }}">#{{ $candidate->id }} {{ $candidate->name }}</option>@endforeach</select>
                                </label>
                                <label>Merge into it
                                    <select name="source_id" required><option value="">Select</option>@foreach ($options as $candidate)<option value="{{ $candidate->id }}">#{{ $candidate->id }} {{ $candidate->name }}</option>@endforeach</select>
                                </label>
                                <label><span>Confirm</span><input type="checkbox" name="confirm_merge" value="1" required></label>
                                <button class="button secondary" type="submit">Merge + save head</button>
                            </form>
                        @endif
                        @if (in_array($review->status, ['needs_review', 'missing'], true) && $options->isEmpty())
                            <form class="match-action" method="post" action="{{ route('sls.organizations.campaignReview.create', $review) }}">
                                @csrf
                                <label>Classification
                                    <select name="organization_type" required>
                                        <option value="government_agency">Government agency</option>
                                        <option value="pension_fund">Pension fund</option>
                                        <option value="other">Other</option>
                                    </select>
                                </label>
                                <label><span>Confirmed distinct</span><input type="checkbox" name="confirm_distinct" value="1" required></label>
                                <button class="button" type="submit">Add to SLS</button>
                            </form>
                        @endif
                        @if ($review->matchedOrganization)
                            <p class="match-muted">Linked to <a href="{{ route('sls.organizations.show', $review->matchedOrganization) }}">#{{ $review->matchedOrganization->id }} {{ $review->matchedOrganization->name }}</a></p>
                            @if ($review->head_name && ! $review->matchedOrganization->contacts->contains(fn ($contact) => \App\Services\CampaignOrganizationMatcher::normalize($contact->person_name) === \App\Services\CampaignOrganizationMatcher::normalize($review->head_name)))
                                <form method="post" action="{{ route('sls.organizations.campaignReview.head', $review) }}">
                                    @csrf
                                    <button class="button secondary" type="submit">Add head contact</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        {{ $reviews->links() }}
    @endif
</div>
@endsection
