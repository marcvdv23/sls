<?php

namespace App\Http\Controllers;

use App\Models\CampaignOrganizationReview;
use App\Models\MarketOrganization;
use App\Models\Product;
use App\Services\AccessControlService;
use App\Services\CampaignOrganizationMatcher;
use App\Services\CampaignHeadContactService;
use App\Services\MarketOrganizationMergeService;
use App\Support\WorkspaceContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignOrganizationReviewController extends Controller
{
    private function authorizeReview(string $action = 'view'): void
    {
        abort_unless(auth()->user() && app(AccessControlService::class)->can(auth()->user(), 'source_maintenance', $action), 403);
        abort_unless(WorkspaceContext::current()?->workspace_key === 'social_security', 404);
    }

    public function index(Request $request)
    {
        $this->authorizeReview();
        $status = $request->query('status', 'needs_review');
        if (! in_array($status, ['needs_review', 'matched', 'missing', 'all'], true)) {
            $status = 'needs_review';
        }
        $query = CampaignOrganizationReview::query()->where('campaign_key', CampaignOrganizationMatcher::CAMPAIGN);
        $counts = (clone $query)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $reviews = $query->when($status !== 'all', fn ($builder) => $builder->where('status', $status))
            ->when($request->filled('q'), fn ($builder) => $builder->where(fn ($inner) => $inner
                ->where('organization_name', 'like', '%' . $request->query('q') . '%')
                ->orWhere('country', 'like', '%' . $request->query('q') . '%')))
            ->orderBy('country')->orderBy('organization_name')->paginate(25)->withQueryString();
        $reviews->getCollection()->load('matchedOrganization.contacts');
        $candidateIds = $reviews->getCollection()->flatMap(fn ($review) => array_diff($review->candidate_ids ?: [], $review->rejected_ids ?: []))->unique();
        $candidates = MarketOrganization::query()->withCount(['contacts', 'activities', 'tasks', 'communications'])
            ->whereIn('id', $candidateIds)->get()->keyBy('id');

        return view('sls.organizations.campaign-review', compact('reviews', 'candidates', 'counts', 'status'));
    }

    public function import(Request $request, CampaignOrganizationMatcher $matcher)
    {
        $this->authorizeReview('update');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $counts = $matcher->import($request->file('file'));

        return redirect()->route('sls.organizations.campaignReview.index')->with('status',
            "Searched SLS: {$counts['needs_review']} need review, {$counts['matched']} clear matches, {$counts['missing']} without similar records, {$counts['unchanged']} previous decisions kept.");
    }

    public function accept(Request $request, CampaignOrganizationReview $review, CampaignHeadContactService $heads)
    {
        $this->authorizeReview('update');
        $data = $request->validate(['organization_id' => ['required', 'integer']]);
        $organization = DB::transaction(function () use ($review, $data, $heads) {
            $review = CampaignOrganizationReview::query()->lockForUpdate()->findOrFail($review->id);
            $this->assertReviewable($review);
            $organization = $this->candidate($review, (int) $data['organization_id']);
            $heads->attach($review, $organization);
            $review->update([
                'matched_organization_id' => $organization->id,
                'status' => 'matched',
                'match_reason' => 'Match accepted by reviewer; named head linked as a contact.',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            return $organization;
        });

        return back()->with('status', 'Matched to SLS organization #' . $organization->id . ' and saved its named head as a contact. No CRM records were combined.');
    }

    public function reject(Request $request, CampaignOrganizationReview $review)
    {
        $this->authorizeReview('update');
        $data = $request->validate(['organization_id' => ['required', 'integer']]);
        $this->assertReviewable($review);
        $organization = $this->candidate($review, (int) $data['organization_id']);
        $review->update([
            'rejected_ids' => array_values(array_unique([...($review->rejected_ids ?: []), $organization->id])),
            'match_reason' => 'Candidate #' . $organization->id . ' rejected; remaining candidates still require review.',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => null,
        ]);

        return back()->with('status', 'Candidate rejected for this campaign row. The SLS organization was not deleted.');
    }

    public function create(Request $request, CampaignOrganizationReview $review, CampaignHeadContactService $heads)
    {
        $this->authorizeReview('update');
        $data = $request->validate([
            'organization_type' => ['required', 'in:government_agency,pension_fund,other'],
            'confirm_distinct' => ['accepted'],
        ]);
        $this->assertCanCreate($review);
        if (! $review->country_iso) {
            throw ValidationException::withMessages(['country' => 'Resolve the country ISO code before adding this organization.']);
        }

        $organization = DB::transaction(function () use ($review, $data, $heads) {
            $review = CampaignOrganizationReview::query()->lockForUpdate()->findOrFail($review->id);
            $this->assertCanCreate($review);
            $activeIds = array_diff($review->candidate_ids ?: [], $review->rejected_ids ?: []);
            if ($activeIds) {
                throw ValidationException::withMessages(['create' => 'Reject the remaining proposed matches before adding a new organization.']);
            }
            $normalized = CampaignOrganizationMatcher::normalize($review->organization_name);
            $domain = CampaignOrganizationMatcher::domain($review->website_url);
            $duplicate = MarketOrganization::query()->where('country_iso', $review->country_iso)
                ->whereNotIn('status', ['duplicate', 'sanctioned'])
                ->whereNotIn('id', $review->rejected_ids ?: [])
                ->where(fn ($query) => $query->where('name_normalized', $normalized)
                    ->orWhere('name', $review->organization_name)
                    ->when($domain !== '', fn ($inner) => $inner->orWhere('website_domain', $domain)))
                ->first();
            if ($duplicate) {
                throw ValidationException::withMessages(['create' => 'A matching SLS record now exists. Review it before adding another.']);
            }
            $productId = Product::query()->where('name', 'Interact SSAS')->value('id');
            $organization = MarketOrganization::query()->create([
                'product_id' => $productId,
                'name' => $review->organization_name,
                'name_normalized' => $normalized,
                'organization_type' => $data['organization_type'],
                'industry' => $data['organization_type'] === 'pension_fund' ? 'pensions_retirement' : 'social_security',
                'organization_subcategory' => 'other',
                'country' => $review->country,
                'country_raw' => $review->country,
                'country_iso' => $review->country_iso,
                'country_resolution_status' => 'resolved',
                'website_url' => $review->website_url,
                'website_domain' => $domain ?: null,
                'status' => 'active',
                'lead_status' => 'researching',
                'lead_source' => 'Social security heads campaign',
                'source_fingerprint' => hash('sha256', 'campaign-organization|' . WorkspaceContext::currentWorkspaceId() . '|' . $review->id),
            ]);
            $heads->attach($review, $organization);
            $review->update([
                'matched_organization_id' => $organization->id,
                'status' => 'matched',
                'match_reason' => 'Reviewer rejected proposed matches and added a distinct organization.',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            return $organization;
        });

        return back()->with('status', 'Added and linked SLS organization #' . $organization->id . '.');
    }

    public function merge(Request $request, CampaignOrganizationReview $review, MarketOrganizationMergeService $merger, CampaignHeadContactService $heads)
    {
        $this->authorizeReview('update');
        $data = $request->validate([
            'target_id' => ['required', 'integer'],
            'source_id' => ['required', 'integer', 'different:target_id'],
            'confirm_merge' => ['accepted'],
        ]);
        $this->assertReviewable($review);
        $target = $this->candidate($review, (int) $data['target_id']);
        $source = $this->candidate($review, (int) $data['source_id']);
        DB::transaction(function () use ($merger, $target, $source, $review, $heads) {
            $merger->merge($target, $source, auth()->id());
            $heads->attach($review, $target);
            $review->update([
                'candidate_ids' => [$target->id],
                'matched_organization_id' => $target->id,
                'status' => 'matched',
                'match_reason' => 'SLS records merged into #' . $target->id . ' by reviewer.',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);
        });

        return back()->with('status', 'SLS records merged into #' . $target->id . '. Linked records and the named head contact were saved.');
    }

    public function attachHead(CampaignOrganizationReview $review, CampaignHeadContactService $heads)
    {
        $this->authorizeReview('update');
        abort_unless($review->campaign_key === CampaignOrganizationMatcher::CAMPAIGN
            && $review->status === 'matched' && $review->matchedOrganization, 404);
        DB::transaction(fn () => $heads->attach($review, $review->matchedOrganization));

        return back()->with('status', 'Named head is linked to SLS organization #' . $review->matched_organization_id . '.');
    }

    private function assertReviewable(CampaignOrganizationReview $review): void
    {
        abort_unless($review->campaign_key === CampaignOrganizationMatcher::CAMPAIGN && $review->status === 'needs_review', 404);
    }

    private function assertCanCreate(CampaignOrganizationReview $review): void
    {
        abort_unless($review->campaign_key === CampaignOrganizationMatcher::CAMPAIGN
            && in_array($review->status, ['needs_review', 'missing'], true), 404);
    }

    private function candidate(CampaignOrganizationReview $review, int $id): MarketOrganization
    {
        abort_unless(in_array($id, array_diff($review->candidate_ids ?: [], $review->rejected_ids ?: [])), 422);
        $organization = MarketOrganization::query()->where('country_iso', $review->country_iso)
            ->whereNotIn('status', ['duplicate', 'sanctioned'])->findOrFail($id);

        return $organization;
    }
}
