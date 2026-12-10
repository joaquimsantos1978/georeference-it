<?php

namespace App\Http\Controllers;

use App\Mail\CommentNotification;
use App\Models\GeorefSuggestion;
use App\Models\GeorefValidation;
use App\Models\GeorefSuggestionExclusion;
use App\Models\LocalityGroup;
use App\Models\LocalityGroupComment;
use App\Models\Occurrence;
use App\Models\PlatformSetting;
use App\Models\Project;
use App\Models\User;
use App\Support\Notifier;
use App\Support\ProjectCriteriaEvaluator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class GeorefController extends Controller
{
    public function index(Request $request)
    {
        // A bare project id in the URL isn't self-descriptive like a dataset key string,
        // so the title is resolved here (not client-side) for the frontend badge —
        // respecting visibility so a private project's title never leaks to a non-owner
        // via a shared link.
        $projectTitle = null;
        if ($projectId = (int) $request->get('project', 0)) {
            $project = Project::find($projectId);
            if ($project && $project->isVisibleTo(auth()->user())) {
                $projectTitle = $project->title;
            }
        }

        // See Project::operatorsForField()/ProjectCriteriaEvaluator::dropdownOptions() —
        // same field metadata the /projects create/edit form uses, so the advanced-search
        // popup never offers an operator or free-text value the backend would reject.
        $dropdownOptions = collect(Project::DROPDOWN_CRITERIA_FIELDS)
            ->mapWithKeys(fn($f) => [$f => ProjectCriteriaEvaluator::dropdownOptions($f)])
            ->all();

        return view('georef.index', compact('projectTitle', 'dropdownOptions'));
    }

    // Kept identical to Api\OccurrenceController::GEOREFERENCE_PROTOCOL so the API's
    // georeferenceProtocol field is consistent regardless of who/what submitted it.
    private const GEOREFERENCE_PROTOCOL = 'Georeferencing Quick Reference Guide (Zermoglio et al. 2020, https://doi.org/10.35035/e09p-h128)';

    private const OCC_COLUMNS = [
        'id', 'gbif_occurrence_key', 'catalog_number', 'institution_code',
        'collection_code', 'scientific_name', 'georef_status', 'media',
        'gbif_decimal_latitude', 'gbif_decimal_longitude',
        'recorded_by', 'event_date', 'dataset_key', 'basis_of_record', 'type_status',
    ];

    // A group can be empty while its counters still say otherwise: during the monthly import a
    // record whose locality fields changed on GBIF moves to a new group, and the old group's
    // counters are only rebuilt at the end of the run, days later. Fix the counters on sight
    // so it leaves the queues, and tell the caller not to offer or accept it.
    private function dropIfEmpty(LocalityGroup $group): bool
    {
        if ($group->occurrences()->exists()) {
            return false;
        }

        $group->recalculateCounters();

        return true;
    }

    // A record with its own GBIF coordinates only takes part in a georeference of its locality
    // when someone ticks it for correction: it may be far more precise than the locality-wide
    // one (a GPS point inside "Galápagos"). Ticking moves it to 'has_suggestion'; nothing
    // else may.
    private function markForCorrection(LocalityGroup $group, array $occurrenceIds): void
    {
        if (!$occurrenceIds) {
            return;
        }

        $group->occurrences()
            ->whereIn('id', $occurrenceIds)
            ->whereNotNull('gbif_decimal_latitude')
            ->whereIn('georef_status', ['gbif_georeferenced', 'gbif_reviewed'])
            ->update(['georef_status' => 'has_suggestion']);

        $group->recalculateCounters();
    }

    // Records that lose their last suggestion go back to what they were before it.
    private function releaseSuggestedOccurrences(LocalityGroup $group): void
    {
        $group->occurrences()
            ->where('georef_status', 'has_suggestion')
            ->update(['georef_status' => DB::raw("IF(gbif_decimal_latitude IS NULL, 'ungeoreferenced', 'gbif_georeferenced')")]);
    }

    private function groupData(LocalityGroup $group, int $ungeorefOffset = 0): array
    {
        // Single query: fetch up to 5000 for clustering, full cols for first 500 (map markers).
        // The (locality_group_id, gbif_decimal_latitude) index makes this fast.
        $allGeorefOccurrences = Occurrence::where('locality_group_id', $group->id)
            ->whereNotNull('gbif_decimal_latitude')
            ->limit(5000)
            ->get(array_merge(['id', 'gbif_decimal_latitude', 'gbif_decimal_longitude'], self::OCC_COLUMNS));

        $allGeorefIds      = $allGeorefOccurrences->pluck('id')->all();
        $georefOccurrences = $allGeorefOccurrences->take(500);

        $ungeorefStatuses = ['ungeoreferenced', 'has_suggestion'];
        $ungeorefTotal = Occurrence::where('locality_group_id', $group->id)
            ->whereIn('georef_status', $ungeorefStatuses)
            ->count();
        $ungeorefOccurrences = Occurrence::where('locality_group_id', $group->id)
            ->whereIn('georef_status', $ungeorefStatuses)
            ->offset($ungeorefOffset)
            ->limit(100)
            ->get(self::OCC_COLUMNS);

        $suggestions = GeorefSuggestion::where('locality_group_id', $group->id)
            ->where('status', 'pending')
            ->limit(50)
            ->with(['user', 'exclusions'])
            ->get();

        // For system suggestions (no user_id), assign occurrences by proximity to each
        // suggestion's centroid — whichever suggestion is closest claims the occurrence.
        $systemSuggestions = $suggestions->whereNull('user_id')
            ->whereIn('georeference_sources', ['GBIF', 'GBIF_CONSISTENCY_CHECK'])->values();
        $systemClusterIds = [];
        if ($systemSuggestions->count() > 1) {
            foreach ($allGeorefOccurrences as $occ) {
                $minDist = PHP_FLOAT_MAX;
                $nearest = null;
                $oLat = (float)$occ->gbif_decimal_latitude;
                $oLng = (float)$occ->gbif_decimal_longitude;
                foreach ($systemSuggestions as $s) {
                    $dlat = $oLat - (float)$s->decimal_latitude;
                    $dlng = $oLng - (float)$s->decimal_longitude;
                    $dist = $dlat * $dlat + $dlng * $dlng;
                    if ($dist < $minDist) { $minDist = $dist; $nearest = $s->id; }
                }
                $systemClusterIds[$nearest][] = $occ->id;
            }
        }

        $userId = auth()->id();
        $myVotes = $userId
            ? GeorefValidation::whereIn('suggestion_id', $suggestions->pluck('id'))
                ->where('user_id', $userId)
                ->pluck('vote', 'suggestion_id')
            : collect();

        $mapped = $suggestions->map(function ($s) use ($allGeorefIds, $systemClusterIds, $userId, $myVotes) {
            if (is_null($s->user_id)) {
                $clusterIds = $systemClusterIds[$s->id] ?? ($systemClusterIds ? [] : $allGeorefIds);
            } else {
                $excludedIds = $s->exclusions->pluck('occurrence_id')->all();
                $clusterIds = array_values(array_diff($allGeorefIds, $excludedIds));
            }

            return [
                'id'                       => $s->id,
                'decimal_latitude'         => $s->decimal_latitude,
                'decimal_longitude'        => $s->decimal_longitude,
                'coordinate_uncertainty_m' => $s->coordinate_uncertainty_m,
                'total_points'             => $s->total_points,
                'submitted_by'             => $s->submitted_by,
                'georeference_remarks'     => $s->georeference_remarks,
                'cluster_occurrence_ids'   => $clusterIds,
                'cluster_count'            => count($clusterIds),
                'is_own'                   => $userId && $s->user_id === $userId,
                'is_system'                => is_null($s->user_id) && $s->georeference_sources === 'GBIF_CONSISTENCY_CHECK',
                'my_vote'                  => $myVotes->get($s->id),
            ];
        });
        $suggestions = $mapped;

        // The client only needs to know whether ANY occurrence is marked (it flips the 🚫 button
        // to ↩️), so ask for existence, not a count. A real COUNT(*) had to read every matching
        // row because deleted_at isn't in the (locality_group_id, georef_status) index: on the
        // 520k-row "no locality text" group that took ~80s, blew the 20s statement limit and the
        // page then misreported the group as "no longer exists".
        $notGeoreferenceableCount = Occurrence::where('locality_group_id', $group->id)
            ->where('georef_status', 'not_georeferenceable')
            ->exists() ? 1 : 0;

        $comments = LocalityGroupComment::where('locality_group_id', $group->id)
            ->with('user')->latest()->take(20)->get()
            ->map(fn($c) => [
                'user_name'  => $c->user->public_name ? $c->user->name : 'Hidden contributor',
                'body'       => $c->body,
                'created_at' => $c->created_at->diffForHumans(),
            ]);

        // Similar groups: same normalized_locality + county + country_code (excluding this group)
        $similarGroups = [];
        if ($group->normalized_locality) {
            $siblings = LocalityGroup::where('id', '!=', $group->id)
                ->where('normalized_locality', $group->normalized_locality)
                ->where('county', $group->county)
                ->where('country_code', $group->country_code)
                // A common locality name can otherwise return dozens of siblings, each one
                // driving its own query below — capped so a single group load can't balloon
                // into an unbounded number of round-trips.
                ->limit(50)
                ->get(['id', 'verbatim_locality', 'municipality', 'county', 'state_province', 'country_code', 'occurrence_count', 'ungeoreferenced_count', 'pending_count', 'validated_count']);

            // One query for every sibling's suggestions instead of one query per sibling —
            // this loop used to run a fresh GeorefSuggestion query per iteration (N+1), which
            // is exactly the kind of thing that makes loading a single group slow even though
            // next()'s own candidate-selection query is fast: the group itself just has a lot
            // of associated data to gather. "Top 5 per group" is now cut in PHP instead of SQL
            // since there's no per-group LIMIT in a single whereIn query.
            $siblingSuggestionsByGroup = GeorefSuggestion::whereIn('locality_group_id', $siblings->pluck('id'))
                ->where('status', 'pending')
                ->with('user')
                ->get()
                ->groupBy('locality_group_id');

            foreach ($siblings as $sib) {
                $sibSuggestions = $siblingSuggestionsByGroup->get($sib->id, collect())
                    ->take(5)
                    ->map(fn($s) => [
                        'id'                       => $s->id,
                        'decimal_latitude'         => $s->decimal_latitude,
                        'decimal_longitude'        => $s->decimal_longitude,
                        'coordinate_uncertainty_m' => $s->coordinate_uncertainty_m,
                        'submitted_by'             => $s->submitted_by,
                        'georeference_remarks'     => $s->georeference_remarks,
                        'total_points'             => $s->total_points,
                        'is_system'                => is_null($s->user_id) && $s->georeference_sources === 'GBIF_CONSISTENCY_CHECK',
                    ]);

                $similarGroups[] = [
                    'id'                    => $sib->id,
                    'verbatim_locality'     => $sib->verbatim_locality,
                    'municipality'          => $sib->municipality,
                    'county'                => $sib->county,
                    'state_province'        => $sib->state_province,
                    'country_code'          => $sib->country_code,
                    'occurrence_count'      => $sib->occurrence_count,
                    'ungeoreferenced_count' => $sib->ungeoreferenced_count,
                    'pending_count'         => $sib->pending_count,
                    'validated_count'       => $sib->validated_count,
                    'suggestions'           => $sibSuggestions,
                ];
            }
        }

        // Similar locations with an existing coordinate (validated or pending) go first —
        // those are what a user checks against; scrolling past a long tail of fully
        // ungeoreferenced siblings to find them was the actual complaint.
        usort($similarGroups, fn($a, $b) =>
            (($b['validated_count'] > 0 || $b['pending_count'] > 0) ? 1 : 0)
            <=> (($a['validated_count'] > 0 || $a['pending_count'] > 0) ? 1 : 0)
        );

        return [
            'group'               => $group,
            'occurrences'         => $ungeorefOccurrences,
            'ungeoref_total'      => $ungeorefTotal,
            'georef_occurrences'  => $georefOccurrences,
            'not_georeferenceable_count' => $notGeoreferenceableCount,
            'suggestions'         => $suggestions,
            'comments'            => $comments,
            'similar_groups'      => $similarGroups,
        ];
    }

// Bounds the fulltext query cost regardless of how long/word-heavy $focus is — it can be
// hand-typed, but is just as often auto-derived from a group's raw verbatim_locality, which
// runs to a full sentence ("11 mi. WNW of Lebanon, in Bennett Spring State Park, Bennett
// Spring Branch, about midway between the Spring and confluence of the branch with Niangua
// River"). BOOLEAN MODE's default is to OR untouched words together, so cost scales with how
// many (and how common) they are — common words like "state", "park", "spring", "river" each
// match a huge fraction of a 200M+ row corpus, and MySQL has to merge all of those matches
// before any other WHERE filter gets a chance to narrow things down; this was observed taking
// 2+ minutes in production. Keep only the longest words (a cheap proxy for "rarest, most
// distinctive" — short common words like "the"/"park"/"near" lose to proper nouns like
// "Niangua"/"Bennett"), cap the count, and require all of them (+word = AND semantics)
// instead of OR-ing — an intersection of a few rare terms is index-cheap where a union of
// many common ones isn't. Returns null when nothing usable survives (e.g. a bare country
// code), meaning "don't build a focus scope for this at all".
private function focusSearchTerms(string $focus): ?string
{
    $words = $this->focusWords($focus);
    if (empty($words)) return null;
    return implode(' ', array_map(fn($w) => '+' . $w, $words));
}

// Plain-word basis for focusSearchTerms() above (SQL fulltext string) and the PHP-side
// substring filter used when a dataset/project/adhoc restriction is active (see next()) —
// same longest-6-words selection either way, just without the SQL boolean-mode "+" prefix.
private function focusWords(string $focus): array
{
    $words = preg_split('/[^\p{L}\p{N}]+/u', $focus, -1, PREG_SPLIT_NO_EMPTY);
    $words = array_values(array_unique(array_filter($words, fn($w) => mb_strlen($w) >= 4)));
    usort($words, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    return array_slice($words, 0, 6);
}

// Shared by the dataset and project filters in next(): both resolve to a bounded set of
// candidate locality_group ids via `occurrences` (neither dataset_key nor a project's
// criteria/id-list are columns on locality_groups itself — see the callers for why), split
// into ungeoreferenced-vs-pending pools so a mostly-finished dataset/project's first 500
// matching rows being already-validated doesn't starve either pool, and always pushing
// country down into this same query (not left to intersect afterwards) so a multi-country
// scope's 500-row sample stays representative instead of depending on incidental row order.
private function candidateGroupIds(\Closure $scope, array $statuses, array $seenIdsForAttempt, ?string $country, ?int $userId = null): array
{
    return DB::table('occurrences')
        ->tap($scope)
        ->whereIn('occurrences.georef_status', $statuses)
        ->whereNull('occurrences.deleted_at')
        ->when($country, fn($q) => $q->where('occurrences.country_code', $country))
        ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('occurrences.locality_group_id', $seenIdsForAttempt))
        // seenIds above is only this browsing session's exclusion list — it resets on a
        // new tab/session or a different focus/dataset/project key, which let a group the
        // user already submitted a suggestion or cast a vote on resurface as a "next" task
        // (most visible in small projects, where the candidate pool is small enough to
        // cycle back around). This is the persistent, per-user version of that exclusion.
        ->when($userId, fn($q) => $q
            ->whereNotExists(fn($sub) => $sub->select(DB::raw(1))
                ->from('georef_suggestions')
                ->whereColumn('georef_suggestions.locality_group_id', 'occurrences.locality_group_id')
                ->where('georef_suggestions.user_id', $userId))
            ->whereNotExists(fn($sub) => $sub->select(DB::raw(1))
                ->from('georef_validations')
                ->join('georef_suggestions', 'georef_suggestions.id', '=', 'georef_validations.suggestion_id')
                ->whereColumn('georef_suggestions.locality_group_id', 'occurrences.locality_group_id')
                ->where('georef_validations.user_id', $userId)))
        ->limit(500)
        ->pluck('occurrences.locality_group_id')
        ->unique()
        ->all();
}

// Same contract as candidateGroupIds() ($statuses collapsed to a bucket name — 'georef'
// for ['ungeoreferenced'], 'validate' for ['has_suggestion','conflicted']) but reads from
// project_candidate_groups instead of scanning occurrences live — see
// ProjectsRefreshCandidates. country/seenIds/userId are still applied live here (they're
// per-request/per-session, not something a periodic background refresh can precompute),
// but against the small materialized pool instead of the full occurrences table, so this
// stays index-only regardless of how expensive the project's underlying criteria are to
// evaluate.
private function candidateGroupIdsFromCache(int $projectId, string $bucket, array $seenIdsForAttempt, ?string $country, ?int $userId = null): array
{
    return DB::table('project_candidate_groups as pcg')
        ->join('locality_groups as lg', 'lg.id', '=', 'pcg.locality_group_id')
        ->where('pcg.project_id', $projectId)
        ->where('pcg.status_bucket', $bucket)
        ->whereNull('lg.deleted_at')
        ->when($country, fn($q) => $q->where('lg.country_code', $country))
        ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('pcg.locality_group_id', $seenIdsForAttempt))
        ->when($userId, fn($q) => $q
            ->whereNotExists(fn($sub) => $sub->select(DB::raw(1))
                ->from('georef_suggestions')
                ->whereColumn('georef_suggestions.locality_group_id', 'pcg.locality_group_id')
                ->where('georef_suggestions.user_id', $userId))
            ->whereNotExists(fn($sub) => $sub->select(DB::raw(1))
                ->from('georef_validations')
                ->join('georef_suggestions', 'georef_suggestions.id', '=', 'georef_validations.suggestion_id')
                ->whereColumn('georef_suggestions.locality_group_id', 'pcg.locality_group_id')
                ->where('georef_validations.user_id', $userId)))
        ->limit(500)
        ->pluck('pcg.locality_group_id')
        ->unique()
        ->all();
}

public function next(Request $request)
{
    session()->save(); // release session lock before heavy DB work

    $focus         = trim($request->get('focus', ''));
    $focusTerms    = $focus !== '' ? $this->focusSearchTerms($focus) : null;
    $country       = strtoupper(trim($request->get('country', ''))) ?: null;
    $datasetKey    = trim($request->get('dataset', ''));
    $preferredTask = auth()->check() ? auth()->user()->preferred_task : 'georef';

    // Private + not the owner behaves as if no project was given, rather than erroring —
    // a stale/shared link to a project that got made private (or deleted) shouldn't break
    // the whole page, it should just fall back to the unfiltered flow.
    $projectId = (int) $request->get('project', 0) ?: null;
    $project   = $projectId ? Project::find($projectId) : null;
    if ($project && !$project->isVisibleTo(auth()->user())) {
        $project = null;
    }

    // Advanced search's "Apply" (as opposed to "Save as project"): the same AND-only
    // criteria a saved project would use, sent directly as a JSON-encoded conditions array
    // instead of a project id — lets the popup filter the current session live without
    // ever creating a Project row. Malformed/invalid JSON degrades to "no ad-hoc criteria"
    // rather than a 500, same spirit as an unknown/private project id degrading silently.
    $adhocCriteriaRaw = trim($request->get('criteria', ''));
    $adhocCriteria    = null;
    if ($adhocCriteriaRaw !== '') {
        $decoded = json_decode($adhocCriteriaRaw, true);
        if (is_array($decoded)) {
            $adhocCriteria = $decoded;
        }
    }

    // Session-based exclusion list per focus term (persists across skip calls) — keyed by
    // dataset, project, and ad-hoc criteria too, so switching any of them (even with no
    // focus active) doesn't inherit a "seen" list built up under a different/no filter.
    $focusKey  = 'georef_seen_' . md5($focus . '|' . $datasetKey . '|' . $projectId . '|' . $adhocCriteriaRaw);
    // The per-focus list above can't prevent loops on its own: when the page derives the focus
    // from the previous group's locality, the focus text — and so $focusKey — changes on every
    // step, so a few similar localities kept handing each other back (A -> B -> C -> A).
    // A short focus-independent list of the groups served lately is merged in to stop that.
    $recentIds = session('georef_recent_ids', []);
    $seenIds   = array_values(array_unique(array_merge(session($focusKey, []), $recentIds)));

    // Exclude the group the user just acted on (may have been loaded directly, not via /next)
    if ($excludeId = (int) $request->get('exclude')) {
        if (!in_array($excludeId, $recentIds)) {
            $recentIds[] = $excludeId;
        }
        if (!in_array($excludeId, $seenIds)) {
            $seenIds[] = $excludeId;
        }
        session([$focusKey => $seenIds, 'georef_recent_ids' => array_slice($recentIds, -60)]);
    }

    // What the user's preferred_task allows this request to serve — it always applies, with
    // or without a focus (the focus only narrows *where*, never *what kind* of work):
    //   georef   → only groups with no suggestion yet (nothing pending, nothing validated)
    //   validate → only groups that already have a suggestion to vote on
    //   both     → either, regardless of suggestions
    // Guests keep the pre-existing behaviour (they can't vote, and the strict/relaxed passes
    // below already steer them to plain georef tasks).
    $prefWantsGeoref   = in_array($preferredTask, ['georef', 'both']);
    $prefWantsValidate = auth()->check() && in_array($preferredTask, ['validate', 'both']);
    $georefOnlyUser    = auth()->check() && $preferredTask === 'georef';
    $noSuggestionYet   = fn($q) => $q->where('pending_count', 0)->where('validated_count', 0);
    // Inside a focus the guest flow used to try both kinds of work; signed-in users follow their preference.
    $focusTryGeoref   = auth()->check() ? $prefWantsGeoref : true;
    $focusTryValidate = auth()->check() ? $prefWantsValidate : true;

    // Groups a signed-in user can still usefully vote on: no pending suggestion of their own
    // (they can't vote on it) and no vote of theirs on any suggestion there yet. A group they
    // already voted on stays pending_count > 0 until it validates, so without this it kept
    // coming back around.
    $validatableByMe = fn($q) => auth()->check()
        ? $q->whereDoesntHave('suggestions', fn($s) => $s->where('user_id', auth()->id())->where('status', 'pending'))
            ->whereDoesntHave('suggestions', fn($s) => $s->whereHas('validations', fn($v) => $v->where('user_id', auth()->id())))
        : $q;

    // Prefer what people did over what the system generated: groups that have at least one
    // suggestion by a person (an account, or an anonymous visitor) come before groups that only
    // have system suggestions. The list ([id, country, province, county] per group) is refreshed
    // by RefreshImpactCounts every 10 minutes; empty until its first run, which just means
    // "no priority" — the old behaviour.
    //
    // The locality scope is applied to it in PHP, never combined with the id list in SQL: with
    // a scope column in the same WHERE the planner walks that column's index testing the list
    // row by row (12s measured for country=PT), while primary-key lookups of the handful of ids
    // that survive the PHP filter are instant.
    $humanGroups   = Cache::get('georef:human_suggestion_groups', []);
    $humanGroupIds = array_column($humanGroups, 0);
    $humanIdsInScope = function (array $criteria) use ($humanGroups): array {
        $norm = fn($v) => mb_strtolower(trim((string) $v));
        $ids  = [];
        foreach ($humanGroups as [$id, $cc, $province, $county]) {
            if (isset($criteria['country'])  && $norm($cc)       !== $norm($criteria['country']))  continue;
            if (isset($criteria['province']) && $norm($province) !== $norm($criteria['province'])) continue;
            if (isset($criteria['county'])   && $norm($county)   !== $norm($criteria['county']))   continue;
            $ids[] = $id;
        }
        return $ids;
    };
    // Even a plain whereIn('id', <1.4k ids>) took ~13s on locality_groups: above ~200 values
    // MariaDB stops probing the index and estimates rows from statistics, then picks a wide
    // index scan. FORCE INDEX (PRIMARY) makes it the primary-key lookups it should be (0.04s).
    $humanGroupQuery = fn(array $ids) => LocalityGroup::from(DB::raw('`locality_groups` FORCE INDEX (PRIMARY)'))
        ->whereIn('id', $ids);

    // Priority: sibling of just-completed group (same normalized_locality + county + country)
    // Skip when focus, a dataset, a project, or ad-hoc criteria are active — the user
    // explicitly changed context, and a plain locality sibling isn't guaranteed to match.
    if ($excludeId && $focus === '' && $datasetKey === '' && !$project && !$adhocCriteria) {
        $sibling = LocalityGroup::where('id', '!=', $excludeId)
            ->whereNotIn('id', $seenIds)
            ->where(function ($q) use ($excludeId) {
                $ref = LocalityGroup::select('normalized_locality', 'county', 'country_code')
                    ->where('id', $excludeId)->first();
                if ($ref && $ref->normalized_locality) {
                    $q->where('normalized_locality', $ref->normalized_locality)
                      ->where('county', $ref->county)
                      ->where('country_code', $ref->country_code);
                } else {
                    $q->whereRaw('0'); // no siblings if not normalized yet
                }
            })
            ->where('occurrence_count', '>', 0)
            ->where(function ($q) use ($prefWantsGeoref, $prefWantsValidate, $georefOnlyUser, $noSuggestionYet) {
                if ($prefWantsGeoref) {
                    $q->orWhere(fn($g) => $g->where('ungeoreferenced_count', '>', 0)
                        ->when($georefOnlyUser, $noSuggestionYet));
                }
                if ($prefWantsValidate) $q->orWhere('pending_count', '>', 0);
                if (!$prefWantsGeoref && !$prefWantsValidate) $q->whereRaw('0');
            })
            ->tap($validatableByMe)
            ->when(auth()->check(), fn($q) => $q->whereDoesntHave('suggestions', fn($s) =>
                $s->where('user_id', auth()->id())->where('status', 'pending')
            ))
            ->limit(20)
            ->get()
            // Only a sibling with a person's suggestion jumps the queue for validation (checked in
            // PHP — an id list in this WHERE risks a bad plan); one that only has system suggestions
            // is left to the normal scope loop below, which serves humans first and then system.
            ->first(function ($g) use ($prefWantsGeoref, $prefWantsValidate, $georefOnlyUser, $humanGroupIds) {
                if ($prefWantsGeoref && $g->ungeoreferenced_count > 0
                    && (!$georefOnlyUser || ($g->pending_count == 0 && $g->validated_count == 0))) {
                    return true;
                }
                return $prefWantsValidate && $g->pending_count > 0 && in_array($g->id, $humanGroupIds);
            });

        if ($sibling && !$this->dropIfEmpty($sibling)) {
            $seenIds[]   = $sibling->id;
            $recentIds[] = $sibling->id;
            session([
                $focusKey              => $seenIds,
                'georef_recent_ids'    => array_slice($recentIds, -60),
                'georef_last_province' => $sibling->state_province,
                'georef_last_county'   => $sibling->county,
                'georef_last_country'  => $sibling->country_code,
            ]);
            return response()->json($this->groupData($sibling));
        }
    }

    // Build reusable locality-scope constraints in order of specificity:
    // 1. focus text match, 2. last served county, 3. last served province, 4. country, 5. any
    $lastProvince = session('georef_last_province');
    $lastCounty   = session('georef_last_county');

    // A stored province/county belongs to whatever country was last worked in. If the
    // request now explicitly asks for a different country (session left on an Angola
    // province, user opens ?country=PT), that region is meaningless here — drop it so the
    // scope loop can't build an impossible WHERE state_province=X AND country_code=Y.
    if ($country && ($lastCountry = session('georef_last_country')) && $lastCountry !== $country) {
        $lastProvince = null;
        $lastCounty   = null;
    }

    // If no session location but we have the excluded group, seed from it — unless it's in
    // a different country than the one explicitly requested.
    if ($focus === '' && !$lastCounty && !$lastProvince && $excludeId) {
        $ref = LocalityGroup::select('state_province', 'county', 'country_code')
            ->find($excludeId);
        if ($ref && (!$country || $ref->country_code === $country)) {
            $lastCounty   = $ref->county;
            $lastProvince = $ref->state_province;
            if (!$country) $country = $ref->country_code ?: null;
        }
    }

    $scopes = [];
    $hasFocusScope = $focusTerms !== null;
    // $scopeCriteria mirrors $scopes entry for entry, as plain values, so the humans-first pass
    // can apply the same scope in PHP (see $humanIdsInScope). The focus scope is handled in its
    // own branch, hence the empty placeholder.
    $scopeCriteria = [];
    if ($hasFocusScope) {
        // Focus is an explicit user intent — don't restrict by country so "Braga" finds PT groups even if country=AT
        $scopes[] = fn($q) => $q->whereRaw(
            'MATCH(locality_string) AGAINST(? IN BOOLEAN MODE)',
            [$focusTerms]
        );
        $scopeCriteria[] = [];
    }
    if ($lastCounty) {
        $scopes[] = fn($q) => $q->where('county', $lastCounty)
            ->when($country, fn($q2) => $q2->where('country_code', $country));
        $scopeCriteria[] = ['county' => $lastCounty, 'country' => $country];
    }
    if ($lastProvince) {
        $scopes[] = fn($q) => $q->where('state_province', $lastProvince)
            ->when($country, fn($q2) => $q2->where('country_code', $country));
        $scopeCriteria[] = ['province' => $lastProvince, 'country' => $country];
    }
    if ($country) {
        $scopes[] = fn($q) => $q->where('country_code', $country);
        $scopeCriteria[] = ['country' => $country];
    } else {
        $scopes[] = fn($q) => $q; // fallback: any (skip when country filter is active)
        $scopeCriteria[] = [];
    }

    // Hides groups whose verbatim_locality is obviously corrupted by the original import's
    // parsing bug (a stray quote desynced column boundaries, so several unrelated DWC
    // fields — collector name, event date, catalog number, scientific name — got
    // concatenated into one locality string), or whose country_code got truncated by a
    // separate LOAD DATA escaping bug (both fixed at import time; existing rows need a
    // full reprocessing pass — see RefreshImpactCounts::compute() for the exact
    // detection signatures). That detection needs a REGEXP with no index to use, which
    // made every candidate-selection query below pay for a full row fetch per candidate
    // instead of an index-only scan — a single country-scoped request was observed
    // taking 10-35s from this alone. RefreshImpactCounts recomputes the id list hourly
    // and caches it forever; excluding by id here is a plain indexed lookup instead.
    $corruptedIds = Cache::get('georef:corrupted_group_ids', []);
    $excludeCorrupted = fn($q) => $q->whereNotIn('id', $corruptedIds);

    // dataset_key isn't a column on locality_groups (a group can hold occurrences from
    // several datasets sharing the same locality text — see project notes on why Datasets'
    // own stats stay a separate pipeline), so "only this dataset" can't be a plain ->where()
    // like country_code. Resolve it to a bounded set of candidate group ids via
    // candidateGroupIds(), using the (dataset_key, georef_status) composite index added in
    // b8a7ce9 (built for exactly this kind of lookup). Recomputed per seenIds attempt below
    // (not just once) so the "retry with seenIds relaxed" fallback actually sees the wider
    // candidate set instead of the original one.
    $datasetRestrictions = function (array $seenIdsForAttempt) use ($datasetKey, $country) {
        if ($datasetKey === '') {
            $noop = fn($q) => $q;
            return [$noop, $noop];
        }
        $scope = fn($q) => $q->where('occurrences.dataset_key', $datasetKey);
        $georefIds  = $this->candidateGroupIds($scope, ['ungeoreferenced'], $seenIdsForAttempt, $country, auth()->id());
        $pendingIds = $this->candidateGroupIds($scope, ['has_suggestion', 'conflicted'], $seenIdsForAttempt, $country, auth()->id());
        return [fn($q) => $q->whereIn('id', $georefIds), fn($q) => $q->whereIn('id', $pendingIds)];
    };

    // Same shape as $datasetRestrictions, different source: a project's membership is
    // either a pasted list of GBIF occurrence keys (id_list — indexed, cheap whereIn, stays
    // live) or AND-only criteria evaluated by ProjectsRefreshCandidates into
    // project_candidate_groups (criteria — reads from that materialized pool via
    // candidateGroupIdsFromCache() instead of scanning occurrences live). Criteria fields
    // aren't all indexed (a leading-wildcard 'contains' on a field with no FULLTEXT index
    // falls back to LIKE, i.e. a real full scan — see ProjectCriteriaEvaluator), which made
    // this a 100+ second live query for a project combining an indexed field with one of
    // those, blocking a user request outright. Paying that cost once per background refresh
    // cycle instead of once per request is the whole point.
    $projectRestrictions = function (array $seenIdsForAttempt) use ($project, $country) {
        if (!$project) {
            $noop = fn($q) => $q;
            return [$noop, $noop];
        }
        if ($project->mode === 'id_list') {
            $scope = fn($q) => $q->whereIn('occurrences.gbif_occurrence_key', $project->submitted_keys ?? []);
            $georefIds  = $this->candidateGroupIds($scope, ['ungeoreferenced'], $seenIdsForAttempt, $country, auth()->id());
            $pendingIds = $this->candidateGroupIds($scope, ['has_suggestion', 'conflicted'], $seenIdsForAttempt, $country, auth()->id());
        } else {
            $georefIds  = $this->candidateGroupIdsFromCache($project->id, 'georef', $seenIdsForAttempt, $country, auth()->id());
            $pendingIds = $this->candidateGroupIdsFromCache($project->id, 'validate', $seenIdsForAttempt, $country, auth()->id());
        }
        return [fn($q) => $q->whereIn('id', $georefIds), fn($q) => $q->whereIn('id', $pendingIds)];
    };

    // Advanced search's "Apply" — same criteria mechanism as a project, but the conditions
    // arrive raw in the request instead of being read off a saved Project row (see
    // $adhocCriteria above). Lets the popup filter live without ever persisting anything;
    // "Save as project" is a separate action that actually creates the Project row.
    $adhocRestrictions = function (array $seenIdsForAttempt) use ($adhocCriteria, $country) {
        if (!$adhocCriteria) {
            $noop = fn($q) => $q;
            return [$noop, $noop];
        }
        [$where, $bindings] = ProjectCriteriaEvaluator::toSqlWhere($adhocCriteria);
        $scope = $where !== '' ? fn($q) => $q->whereRaw($where, $bindings) : fn($q) => $q;
        $georefIds  = $this->candidateGroupIds($scope, ['ungeoreferenced'], $seenIdsForAttempt, $country, auth()->id());
        $pendingIds = $this->candidateGroupIds($scope, ['has_suggestion', 'conflicted'], $seenIdsForAttempt, $country, auth()->id());
        return [fn($q) => $q->whereIn('id', $georefIds), fn($q) => $q->whereIn('id', $pendingIds)];
    };

    $group  = null;
    $userId = auth()->check() ? auth()->id() : null;

    // A group with pending_count > 0 already has someone else's suggestion sitting on
    // it — resolving that requires voting, which an anonymous visitor can't do, so it
    // reads as "why is there already an answer here?" on what's supposed to be their
    // first plain georef task. A group with a "similar locality" sibling (same
    // normalized_locality + county + country_code) invites a comparison an unregistered
    // first-timer has no context for yet. Neither disqualifies a group outright — try
    // every scope (country → wider fallbacks) with both restrictions first, and only
    // relax them (second pass, identical scopes) if that comes up completely empty,
    // rather than dropping a restriction while there's still unexplored geography.
    $strictPasses = $userId === null ? [true, false] : [false];

    // Same signature as groupData()'s "similar groups" query, but existence-only and
    // capped to the (at most 50) candidates already fetched — the composite index on
    // (normalized_locality, county, country_code) makes each check a fast index lookup.
    $hasSimilarSibling = fn(LocalityGroup $g) => $g->normalized_locality && LocalityGroup::where('id', '!=', $g->id)
        ->where('normalized_locality', $g->normalized_locality)
        ->where('county', $g->county)
        ->where('country_code', $g->country_code)
        ->exists();

    // A small country/focus bucket (e.g. a country with only 1-2 eligible groups) can
    // exhaust every scope purely because its only candidate(s) are already in $seenIds —
    // that's "everything here was already shown this session", not "there's no work",
    // but without this second attempt it returns group:null and the UI reads as if the
    // country had nothing at all. Only spend the extra queries when seenIds could
    // plausibly be the reason (non-empty) and only after a real exhaustion.
    $seenIdsAttempts = $seenIds ? [$seenIds, []] : [$seenIds];

    // A scoped candidate query (the province/county passes especially) over the
    // locality_groups table while it's under a monthly GBIF import's write churn can hit
    // the web statement timeout and throw — catch it so the request falls through to the
    // fast fallback below instead of 500ing outright.
    try {
    foreach ($seenIdsAttempts as $attempt => $seenIdsForAttempt) {
      [$restrictDatasetGeoref, $restrictDatasetValidate] = $datasetRestrictions($seenIdsForAttempt);
      [$restrictProjectGeoref, $restrictProjectValidate] = $projectRestrictions($seenIdsForAttempt);
      [$restrictAdhocGeoref, $restrictAdhocValidate] = $adhocRestrictions($seenIdsForAttempt);
      foreach ($strictPasses as $strict) {
        foreach ($scopes as $scopeIdx => $scope) {
          $isFocusScope = ($hasFocusScope && $scopeIdx === 0);

          // Within the focus scope, always try both task types regardless of preference
          // (the user explicitly said where they want to work — show any available work there)
          $wantsValidate = $userId && ($isFocusScope || in_array($preferredTask, ['validate', 'both']));
          $wantsGeoref   = $isFocusScope || in_array($preferredTask, ['georef', 'both']);

          // Try georef first (preferred outcome for most users), then validate
          if ($isFocusScope) {
              // A dataset/project/adhoc restriction already resolves to a small (<=500)
              // bounded id list via candidateGroupIds(). Combining that with a SQL fulltext
              // MATCH in the same WHERE clause lets MySQL freely choose to scan the fulltext
              // index first — which can match many thousands of rows for an ordinary word
              // like "Galápagos" long before ever intersecting with the small id list —
              // observed taking 190+ seconds in production. When a restriction is active,
              // skip the fulltext index entirely and filter the already-small restricted
              // set in PHP instead: same "require every distinctive word" semantics as
              // focusSearchTerms(), just applied to <=500 in-memory rows, not the full table.
              $hasScopeRestriction = $datasetKey !== '' || $project || $adhocCriteria;

              if ($hasScopeRestriction) {
                  $focusWords = $this->focusWords($focus);
                  $matchesFocusWords = function (LocalityGroup $g) use ($focusWords) {
                      $haystack = mb_strtolower($g->locality_string ?? '');
                      foreach ($focusWords as $word) {
                          if (mb_stripos($haystack, $word) === false) return false;
                      }
                      return true;
                  };

                  $candidates = !$focusTryGeoref ? collect() : LocalityGroup::where('ungeoreferenced_count', '>', 0)
                      ->where('occurrence_count', '>', 0)
                      ->where('occurrence_count', '<', 10000)
                      ->when($georefOnlyUser, $noSuggestionYet)
                      ->when($country, fn($q) => $q->where('country_code', $country))
                      ->tap($excludeCorrupted)
                      ->tap($restrictDatasetGeoref)
                      ->tap($restrictProjectGeoref)
                      ->tap($restrictAdhocGeoref)
                      ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                      ->limit(500)
                      ->get()
                      ->filter($matchesFocusWords)
                      ->values();

                  if ($candidates->isEmpty() && $focusTryValidate) {
                      // Humans first (country applied in PHP via $humanIdsInScope), then system.
                      if ($humanIds = $humanIdsInScope(['country' => $country])) {
                          $candidates = $humanGroupQuery($humanIds)
                              ->where('pending_count', '>', 0)
                              ->where('occurrence_count', '>', 0)
                              ->where('occurrence_count', '<', 10000)
                              ->tap($excludeCorrupted)
                              ->tap($restrictDatasetValidate)
                              ->tap($restrictProjectValidate)
                              ->tap($restrictAdhocValidate)
                              ->tap($validatableByMe)
                              ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                              ->get()
                              ->filter($matchesFocusWords)
                              ->values();
                      }
                      if ($candidates->isEmpty()) {
                          $candidates = LocalityGroup::where('pending_count', '>', 0)
                              ->where('occurrence_count', '>', 0)
                              ->where('occurrence_count', '<', 10000)
                              ->when($country, fn($q) => $q->where('country_code', $country))
                              ->tap($excludeCorrupted)
                              ->tap($restrictDatasetValidate)
                              ->tap($restrictProjectValidate)
                              ->tap($restrictAdhocValidate)
                              ->tap($validatableByMe)
                              ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                              ->limit(500)
                              ->get()
                              ->filter($matchesFocusWords)
                              ->values();
                      }
                  }
              } else {
                  // Try ungeoreferenced first, then pending — avoids OR which can't use composite indexes
                  $focusMatch = fn($q) => $q->whereRaw(
                      'MATCH(locality_string) AGAINST(? IN BOOLEAN MODE)',
                      [$focusTerms]
                  )->when($country, fn($q2) => $q2->where('country_code', $country));

                  // No ORDER BY — fulltext index is used directly; we random() the results anyway
                  $candidates = !$focusTryGeoref ? collect() : LocalityGroup::where('ungeoreferenced_count', '>', 0)
                      ->where('occurrence_count', '>', 0)
                      ->where('occurrence_count', '<', 10000)
                      ->when($georefOnlyUser, $noSuggestionYet)
                      ->tap($focusMatch)
                      ->tap($excludeCorrupted)
                      ->tap($restrictDatasetGeoref)
                      ->tap($restrictProjectGeoref)
                      ->tap($restrictAdhocGeoref)
                      ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                      ->limit(50)
                      ->get();

                  if ($candidates->isEmpty() && $focusTryValidate) {
                      // Humans first, as primary-key lookups filtered by the focus words in PHP —
                      // never a fulltext MATCH combined with an id list (the planner can pick the
                      // fulltext index first and take minutes, see the note on the restricted branch).
                      if ($humanIds = $humanIdsInScope(['country' => $country])) {
                          $focusWordsHuman = $this->focusWords($focus);
                          $candidates = $humanGroupQuery($humanIds)
                              ->where('pending_count', '>', 0)
                              ->where('occurrence_count', '>', 0)
                              ->where('occurrence_count', '<', 10000)
                              ->tap($excludeCorrupted)
                              ->tap($restrictDatasetValidate)
                              ->tap($restrictProjectValidate)
                              ->tap($restrictAdhocValidate)
                              ->tap($validatableByMe)
                              ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                              ->get()
                              ->filter(function (LocalityGroup $g) use ($focusWordsHuman) {
                                  $haystack = mb_strtolower($g->locality_string ?? '');
                                  foreach ($focusWordsHuman as $word) {
                                      if (mb_stripos($haystack, $word) === false) return false;
                                  }
                                  return true;
                              })
                              ->values();
                      }
                      if ($candidates->isEmpty()) {
                          $candidates = LocalityGroup::where('pending_count', '>', 0)
                              ->where('occurrence_count', '>', 0)
                              ->where('occurrence_count', '<', 10000)
                              ->tap($focusMatch)
                              ->tap($excludeCorrupted)
                              ->tap($restrictDatasetValidate)
                              ->tap($restrictProjectValidate)
                              ->tap($restrictAdhocValidate)
                              ->tap($validatableByMe)
                              ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                              ->limit(50)
                              ->get();
                      }
                  }
              }

              $group = $candidates->isNotEmpty() ? $candidates->random() : null;

              if (!$group) {
                  // Focus exhausted — fall through to country/province scopes with a flag
                  session()->forget($focusKey); // reset so user can revisit later
                  continue; // keep iterating remaining scopes
              }
          } else {
              if ($wantsGeoref) {
                  $georefCandidates = LocalityGroup::where('ungeoreferenced_count', '>', 0)
                      ->where('occurrence_count', '>', 0)
                      ->where('occurrence_count', '<', 10000)
                      ->when($georefOnlyUser, $noSuggestionYet)
                      ->tap($scope)
                      ->tap($excludeCorrupted)
                      ->tap($restrictDatasetGeoref)
                      ->tap($restrictProjectGeoref)
                      ->tap($restrictAdhocGeoref)
                      ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                      ->when($strict, fn($q) => $q->where('pending_count', 0))
                      ->orderByDesc('occurrence_count')
                      ->limit(50)
                      ->get();
                  if ($strict) {
                      $georefCandidates = $georefCandidates->reject($hasSimilarSibling);
                  }
                  $group = $georefCandidates->isNotEmpty() ? $georefCandidates->random() : null;
              }

              if (!$group && $wantsValidate) {
                  // Humans first: groups in this scope with a suggestion made by a person...
                  $validateCandidates = collect();
                  if ($humanIds = $humanIdsInScope($scopeCriteria[$scopeIdx] ?? [])) {
                      $validateCandidates = $humanGroupQuery($humanIds)
                          ->where('pending_count', '>', 0)
                          ->where('occurrence_count', '>', 0)
                          ->tap($excludeCorrupted)
                          ->tap($restrictDatasetValidate)
                          ->tap($restrictProjectValidate)
                          ->tap($restrictAdhocValidate)
                          ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                          ->tap($validatableByMe)
                          ->get();
                  }
                  // ...then, only if there are none, groups that only have system suggestions.
                  if ($validateCandidates->isEmpty()) {
                      $validateCandidates = LocalityGroup::where('pending_count', '>', 0)
                          ->where('occurrence_count', '>', 0)
                          ->tap($scope)
                          ->tap($excludeCorrupted)
                          ->tap($restrictDatasetValidate)
                          ->tap($restrictProjectValidate)
                          ->tap($restrictAdhocValidate)
                          ->when($seenIdsForAttempt, fn($q) => $q->whereNotIn('id', $seenIdsForAttempt))
                          ->tap($validatableByMe)
                          ->orderByDesc('pending_count')
                          ->limit(50)
                          ->get();
                  }
                  $group = $validateCandidates->isNotEmpty() ? $validateCandidates->random() : null;
              }
          }

          if ($group) break;
        }
        if ($group) break;
      }
      if ($group) break;
    }
    } catch (\Illuminate\Database\QueryException $e) {
        \Illuminate\Support\Facades\Log::warning('georef/next scope query failed (likely statement timeout during GBIF import): ' . $e->getMessage());
        $group = null;
    }

    // Fast last resort when the scoped machinery timed out or came up empty: a plain
    // country-filtered scan with no ORDER BY, so it stops at the first 50 rows the index
    // yields instead of sorting the whole match set — cheap enough to survive the import.
    //
    // ONLY for the plain "any locality (optionally in country X)" flow. A project /
    // dataset / advanced-search filter must never be silently bypassed: if one is active
    // and the scopes found nothing — including because its candidate set isn't built yet
    // (ProjectsRefreshCandidates is paused during the monthly import) — the honest answer
    // is group:null, not an unrelated specimen.
    if (!$group && !$project && $datasetKey === '' && !$adhocCriteria) {
        try {
            // Follow the preference here too: a validate-only user gets a group with a pending
            // suggestion to vote on, not a georeferencing task.
            $fallback = LocalityGroup::query()
                ->when($prefWantsGeoref,
                    fn($q) => $q->where('ungeoreferenced_count', '>', 0)->when($georefOnlyUser, $noSuggestionYet),
                    fn($q) => $q->where('pending_count', '>', 0)->tap($validatableByMe))
                ->where('occurrence_count', '>', 0)
                ->where('occurrence_count', '<', 10000)
                ->when($country, fn($q) => $q->where('country_code', $country))
                ->tap($excludeCorrupted)
                ->when($seenIds, fn($q) => $q->whereNotIn('id', $seenIds))
                ->limit(50)
                ->get();
            $group = $fallback->isNotEmpty() ? $fallback->random() : null;
        } catch (\Illuminate\Database\QueryException $e) {
            \Illuminate\Support\Facades\Log::warning('georef/next fallback query also failed: ' . $e->getMessage());
        }
    }

    if (!$group) {
        return response()->json(['group' => null]);
    }

    if ($this->dropIfEmpty($group)) {
        $skipped = (int) $request->attributes->get('empty_groups_skipped', 0);
        if ($skipped >= 5) {
            return response()->json(['group' => null]);
        }
        $request->attributes->set('empty_groups_skipped', $skipped + 1);

        return $this->next($request);
    }

    // Found only after dropping the seenIds exclusion — this session's "seen" list no
    // longer reflects reality for this context (everything left was already shown), so
    // reset it instead of leaving it to immediately re-exhaust on the very next request.
    if (($attempt ?? 0) === 1) {
        session()->forget($focusKey);
        $seenIds   = [];
        $recentIds = [];
    }

    // Remember this group as seen (per focus term, and in the focus-independent recent list)
    // and store geographic coherence
    $seenIds[]   = $group->id;
    $recentIds[] = $group->id;
    session([
        $focusKey              => $seenIds,
        'georef_recent_ids'    => array_slice($recentIds, -60),
        'georef_last_province' => $group->state_province,
        'georef_last_county'   => $group->county,
        'georef_last_country'  => $group->country_code,
    ]);

    return response()->json($this->groupData($group));
}

    public function group(Request $request, int $groupId)
    {
        session()->save(); // release session lock before heavy DB work
        $group = LocalityGroup::findOrFail($groupId);
        if ($this->dropIfEmpty($group)) {
            return response()->json(['group' => null]); // shown as "no longer exists"
        }
        session([
            'georef_last_province' => $group->state_province,
            'georef_last_county'   => $group->county,
            'georef_last_country'  => $group->country_code,
        ]);
        return response()->json($this->groupData($group));
    }

    public function groupUngeorefOccurrences(Request $request, int $groupId)
    {
        session()->save();
        $group = LocalityGroup::findOrFail($groupId);
        $offset = max(0, (int) $request->get('offset', 0));
        $occurrences = Occurrence::where('locality_group_id', $group->id)
            ->whereIn('georef_status', ['ungeoreferenced', 'has_suggestion'])
            ->offset($offset)
            ->limit(100)
            ->get(self::OCC_COLUMNS);
        return response()->json(['occurrences' => $occurrences]);
    }

    // For localities with no usable info at all ("in the woods", no place name or even
    // country) — applies to the whole group (not a single occurrence), keeping every
    // ungeoreferenced/has_suggestion occurrence in it from being served up as work again
    // to this or any other user, without requiring a real (impossible) coordinate.
    public function markGroupNotGeoreferenceable(Request $request, int $groupId): \Illuminate\Http\JsonResponse
    {
        session()->save();

        $group = LocalityGroup::findOrFail($groupId);

        return $this->applyNotGeoreferenceable($group, true);
    }

    // Normal groups run inline; the huge catch-all ones (see the job's header) go to the queue
    // worker, which has no statement time limit, and the client is told it's still in progress.
    private function applyNotGeoreferenceable(LocalityGroup $group, bool $mark): \Illuminate\Http\JsonResponse
    {
        $job = new \App\Jobs\ApplyNotGeoreferenceableToGroup($group->id, $mark, auth()->id());

        if ($group->occurrence_count > \App\Jobs\ApplyNotGeoreferenceableToGroup::QUEUE_THRESHOLD) {
            dispatch($job);

            return response()->json(['success' => true, 'queued' => true]);
        }

        dispatch_sync($job);

        return response()->json(['success' => true]);
    }

    // Reversible by design — anyone (including the original marker) can undo the mark
    // if they disagree, per the "keep it simple but reversible" decision (no multi-user
    // consensus required). Mirrors markGroupNotGeoreferenceable: acts on the whole group.
    public function unmarkGroupNotGeoreferenceable(Request $request, int $groupId): \Illuminate\Http\JsonResponse
    {
        session()->save();

        $group = LocalityGroup::findOrFail($groupId);

        return $this->applyNotGeoreferenceable($group, false);
    }

    // Used by the "see list" link on already-georeferenced matches, which point to a
    // group that's typically fully georeferenced already — groupUngeorefOccurrences()
    // would return nothing there since there's nothing left ungeoreferenced to show.
    public function groupAllOccurrences(Request $request, int $groupId)
    {
        session()->save();
        $group = LocalityGroup::findOrFail($groupId);
        $offset = max(0, (int) $request->get('offset', 0));
        $occurrences = Occurrence::where('locality_group_id', $group->id)
            ->offset($offset)
            ->limit(100)
            ->get(self::OCC_COLUMNS);
        return response()->json(['occurrences' => $occurrences]);
    }

    public function suggestionGeorefOccurrences(Request $request, GeorefSuggestion $suggestion)
    {
        session()->save();
        // Cluster IDs are computed client-side from groupData() and passed here directly.
        $ids = array_filter(array_map('intval', explode(',', $request->get('ids', ''))));
        $occurrences = $ids
            ? Occurrence::whereIn('id', $ids)->get(self::OCC_COLUMNS)
            : collect();
        return response()->json(['occurrences' => $occurrences]);
    }

    public function suggestionVotes(GeorefSuggestion $suggestion): \Illuminate\Http\JsonResponse
    {
        $votes = $suggestion->validations()->with('user')->get()->map(fn($v) => [
            'vote'   => $v->vote,
            'name'   => $v->user ? ($v->user->public_name ? $v->user->name : 'Hidden contributor') : 'Anonymous',
            'points' => $v->points_awarded,
        ]);

        return response()->json([
            'agree'    => $votes->where('vote', 'agree')->values(),
            'disagree' => $votes->where('vote', 'disagree')->values(),
        ]);
    }

    public function occurrencesByIds(Request $request)
    {
        session()->save();
        $ids = array_filter(array_map('intval', explode(',', $request->get('ids', ''))));
        $occurrences = $ids
            ? Occurrence::whereIn('id', $ids)->get(self::OCC_COLUMNS)
            : collect();
        return response()->json(['occurrences' => $occurrences]);
    }

    public function submit(Request $request)
    {
        $validated = $request->validate([
            'locality_group_id'           => 'required|exists:locality_groups,id',
            'decimal_latitude'            => 'required|numeric|between:-90,90',
            'decimal_longitude'           => 'required|numeric|between:-180,180',
            'coordinate_uncertainty_m'    => 'nullable|integer|min:1',
            'georeference_remarks'        => 'nullable|string|max:1000',
            'anon_name'                   => 'nullable|string|max:255',
            'excluded_occurrence_ids'     => 'nullable|array',
            'excluded_occurrence_ids.*'   => 'integer|exists:occurrences,id',
            'correct_occurrence_ids'      => 'nullable|array',
            'correct_occurrence_ids.*'    => 'integer',
            'similar_group_ids'           => 'nullable|array',
            'similar_group_ids.*'         => 'integer|exists:locality_groups,id',
        ]);

        $group = LocalityGroup::findOrFail($validated['locality_group_id']);

        // Emptied since the page was opened (see dropIfEmpty) — there is nothing to attach to.
        if ($this->dropIfEmpty($group)) {
            return response()->json(['success' => false, 'gone' => true], 410);
        }

        // Before any vote: a single vote can be enough to validate.
        $this->markForCorrection($group, $validated['correct_occurrence_ids'] ?? []);

        // Replace the submitter's previous pending suggestion for this group — for authenticated
        // users, match by user_id; for anonymous users (no account), match by session, otherwise
        // the same visitor could pile up unlimited pending suggestions on one group.
        if (auth()->check()) {
            GeorefSuggestion::where('locality_group_id', $group->id)
                ->where('user_id', auth()->id())
                ->where('status', 'pending')
                ->delete();
        } else {
            GeorefSuggestion::where('locality_group_id', $group->id)
                ->whereNull('user_id')
                ->where('session_id', session()->getId())
                ->where('status', 'pending')
                ->delete();
        }

        // If another pending suggestion already has the same coordinates, vote Agree on it instead
        $existing = GeorefSuggestion::where('locality_group_id', $group->id)
            ->where('status', 'pending')
            ->whereRaw('ABS(decimal_latitude  - ?) < 0.0001', [$validated['decimal_latitude']])
            ->whereRaw('ABS(decimal_longitude - ?) < 0.0001', [$validated['decimal_longitude']])
            ->first();

        if ($existing) {
            if (auth()->check()) {
                $this->setVote($existing, auth()->user(), 'agree', true);
                // Disagree with whatever other pending suggestions this user was previously
                // attached to in this group — matching a coordinate they just re-submitted
                // means they no longer stand by a different one.
                GeorefSuggestion::where('locality_group_id', $group->id)
                    ->where('status', 'pending')
                    ->where('id', '!=', $existing->id)
                    ->get()
                    ->each(fn($other) => $this->setVote($other, auth()->user(), 'disagree', true));
            }
            $group->recalculateCounters();
            return response()->json(['success' => true, 'suggestion_id' => $existing->id, 'signup_prompt' => $this->signupPromptDue()]);
        }

        $suggestion = GeorefSuggestion::create([
            'locality_group_id'        => $group->id,
            'locality_group_hash'      => $group->group_hash,
            'occurrence_id'            => $group->occurrences()->first()->id,
            'user_id'                  => auth()->id(),
            'anon_name'                => $validated['anon_name'] ?? null,
            'session_id'               => auth()->check() ? null : session()->getId(),
            'decimal_latitude'         => $validated['decimal_latitude'],
            'decimal_longitude'        => $validated['decimal_longitude'],
            'geodetic_datum'           => 'epsg:4326',
            'coordinate_uncertainty_m' => $validated['coordinate_uncertainty_m'] ?? null,
            'georeference_remarks'     => $validated['georeference_remarks'] ?? null,
            'georeference_protocol'    => self::GEOREFERENCE_PROTOCOL,
            'georeference_sources'     => 'georeference.it',
            'status'                   => 'pending',
            'total_points'             => 0,
            'georeferenced_date'       => now(),
        ]);

        // Exclusions are recorded before the creator's vote, which may validate on the spot.
        $excluded = $validated['excluded_occurrence_ids'] ?? [];
        $weight   = auth()->check() ? auth()->user()->getVoteWeight() : 1;
        foreach ($excluded as $occurrenceId) {
            $suggestion->exclusions()->create([
                'occurrence_id' => $occurrenceId,
                'weight'        => $weight,
            ]);
        }

        if (auth()->check()) {
            $creatorValidation = $this->applyVote($suggestion, auth()->user(), 'agree');
            $suggestion->exclusions()->update(['validation_id' => $creatorValidation->id]);
        }

        $group->occurrences()
            ->whereNotIn('id', $validated['excluded_occurrence_ids'] ?? [])
            ->whereIn('georef_status', ['ungeoreferenced', 'has_suggestion'])
            ->update(['georef_status' => 'has_suggestion']);

        // Submitting a new suggestion means the user no longer stands by any other pending
        // suggestion they'd previously agreed with in this same group.
        if (auth()->check()) {
            GeorefSuggestion::where('locality_group_id', $group->id)
                ->where('status', 'pending')
                ->where('id', '!=', $suggestion->id)
                ->get()
                ->each(fn($other) => $this->setVote($other, auth()->user(), 'disagree', true));
        }

        $group->recalculateCounters();

        // Create suggestions for checked similar groups (same coords/uncertainty/remarks)
        if (!empty($validated['similar_group_ids'])) {
            $similarGroups = LocalityGroup::whereIn('id', $validated['similar_group_ids'])
                ->where('id', '!=', $group->id)
                ->get()
                ->reject(fn($g) => $this->dropIfEmpty($g));

            foreach ($similarGroups as $simGroup) {
                // If the group already has a pending suggestion with the same coordinates, vote Agree on it
                $existing = GeorefSuggestion::where('locality_group_id', $simGroup->id)
                    ->where('status', 'pending')
                    ->whereRaw('ABS(decimal_latitude  - ?) < 0.0001', [$validated['decimal_latitude']])
                    ->whereRaw('ABS(decimal_longitude - ?) < 0.0001', [$validated['decimal_longitude']])
                    ->first();

                if ($existing) {
                    if (auth()->check()) {
                        $this->setVote($existing, auth()->user(), 'agree', true);
                        GeorefSuggestion::where('locality_group_id', $simGroup->id)
                            ->where('status', 'pending')
                            ->where('id', '!=', $existing->id)
                            ->get()
                            ->each(fn($other) => $this->setVote($other, auth()->user(), 'disagree', true));
                    }
                    $simGroup->recalculateCounters();
                    continue;
                }

                // Replace the submitter's previous pending suggestion in this similar group first,
                // same as the main group above — otherwise repeated submissions pile up unbounded.
                if (auth()->check()) {
                    GeorefSuggestion::where('locality_group_id', $simGroup->id)
                        ->where('user_id', auth()->id())
                        ->where('status', 'pending')
                        ->delete();
                } else {
                    GeorefSuggestion::where('locality_group_id', $simGroup->id)
                        ->whereNull('user_id')
                        ->where('session_id', session()->getId())
                        ->where('status', 'pending')
                        ->delete();
                }

                // No existing suggestion — create one
                $simSuggestion = GeorefSuggestion::create([
                    'locality_group_id'        => $simGroup->id,
                    'locality_group_hash'      => $simGroup->group_hash,
                    'occurrence_id'            => $simGroup->occurrences()->first()?->id,
                    'user_id'                  => auth()->id(),
                    'anon_name'                => $validated['anon_name'] ?? null,
                    'session_id'               => auth()->check() ? null : session()->getId(),
                    'decimal_latitude'         => $validated['decimal_latitude'],
                    'decimal_longitude'        => $validated['decimal_longitude'],
                    'geodetic_datum'           => 'epsg:4326',
                    'coordinate_uncertainty_m' => $validated['coordinate_uncertainty_m'] ?? null,
                    'georeference_remarks'     => $validated['georeference_remarks'] ?? null,
                    'georeference_protocol'    => self::GEOREFERENCE_PROTOCOL,
                    'georeference_sources'     => 'georeference.it',
                    'status'                   => 'pending',
                    'total_points'             => 0,
                    'georeferenced_date'       => now(),
                ]);

                if (auth()->check()) {
                    $this->applyVote($simSuggestion, auth()->user(), 'agree', false);

                    GeorefSuggestion::where('locality_group_id', $simGroup->id)
                        ->where('status', 'pending')
                        ->where('id', '!=', $simSuggestion->id)
                        ->get()
                        ->each(fn($other) => $this->setVote($other, auth()->user(), 'disagree', true));
                }

                $simGroup->occurrences()
                    ->whereIn('georef_status', ['ungeoreferenced', 'has_suggestion'])
                    ->update(['georef_status' => 'has_suggestion']);

                $simGroup->recalculateCounters();
            }

        }

        // Log the georef event. Short name-style chain first (clean, e.g. "Bahia") —
        // locality_string is a last-resort fallback only, since it's a long combined
        // string (continent/country/state/county/.../location_remarks, often with the
        // raw continent enum like "SOUTH_AMERICA" leading it) meant for a detail panel,
        // not this compact feed. Only used when the short chain is completely empty.
        $locationLabel = trim(implode(', ', array_filter([
            $group->verbatim_locality, $group->municipality, $group->county,
        ]))) ?: $group->locality_string;
        $activitySource = auth()->check() ? 'user' : 'anonymous';
        DB::table('activity_log')->insert([
            'type'             => 'georef',
            'source'           => $activitySource,
            'user_id'          => auth()->id(),
            'locality_group_id'=> $group->id,
            'occ_count'        => $group->occurrences()->whereNotIn('id', $validated['excluded_occurrence_ids'] ?? [])->count(),
            'lat'              => $validated['decimal_latitude'],
            'lng'              => $validated['decimal_longitude'],
            'uncertainty_m'    => $validated['coordinate_uncertainty_m'] ?? null,
            'remarks'          => $validated['georeference_remarks'] ?? null,
            'country_code'     => $group->country_code,
            'location_label'   => $locationLabel ?: null,
            'created_at'       => now(),
        ]);

        // Log similar group georef events
        if (!empty($validated['similar_group_ids'])) {
            foreach (LocalityGroup::whereIn('id', $validated['similar_group_ids'])->get() as $simGroup) {
                if (!$simGroup->occurrences()->exists()) {
                    continue;
                }
                $simLabel = trim(implode(', ', array_filter([$simGroup->verbatim_locality, $simGroup->municipality, $simGroup->county]))) ?: $simGroup->locality_string;
                DB::table('activity_log')->insert([
                    'type'             => 'georef',
                    'source'           => $activitySource,
                    'user_id'          => auth()->id(),
                    'locality_group_id'=> $simGroup->id,
                    'occ_count'        => $simGroup->occurrence_count ?: 1,
                    'lat'              => $validated['decimal_latitude'],
                    'lng'              => $validated['decimal_longitude'],
                    'uncertainty_m'    => $validated['coordinate_uncertainty_m'] ?? null,
                    'remarks'          => $validated['georeference_remarks'] ?? null,
                    'country_code'     => $simGroup->country_code,
                    'location_label'   => $simLabel ?: null,
                    'created_at'       => now(),
                ]);
            }
        }

        return response()->json(['success' => true, 'suggestion_id' => $suggestion->id, 'signup_prompt' => $this->signupPromptDue()]);
    }

    // Anonymous contributors never hear back about their work (notifications belong to an
    // account), so the first anonymous submission of a session carries an invitation to create
    // one. Once per session on purpose: asked after every submission it would just be nagging.
    private function signupPromptDue(): bool
    {
        if (auth()->check() || session()->has('signup_prompted')) {
            return false;
        }

        session()->put('signup_prompted', true);

        return true;
    }

    // Propagate an agreed suggestion's coordinates to similar groups only (no suggestion created for the main group)
    public function propagateSimilar(Request $request)
    {
        if (!auth()->check()) {
            return response()->json(['success' => false, 'message' => 'Login required'], 401);
        }

        $validated = $request->validate([
            'decimal_latitude'         => 'required|numeric|between:-90,90',
            'decimal_longitude'        => 'required|numeric|between:-180,180',
            'coordinate_uncertainty_m' => 'nullable|integer|min:1',
            'georeference_remarks'     => 'nullable|string|max:1000',
            'similar_group_ids'        => 'required|array|min:1',
            'similar_group_ids.*'      => 'integer|exists:locality_groups,id',
        ]);

        $similarGroups = LocalityGroup::whereIn('id', $validated['similar_group_ids'])->get()
            ->reject(fn($g) => $this->dropIfEmpty($g));

        foreach ($similarGroups as $simGroup) {
            $existing = GeorefSuggestion::where('locality_group_id', $simGroup->id)
                ->where('status', 'pending')
                ->whereRaw('ABS(decimal_latitude  - ?) < 0.0001', [$validated['decimal_latitude']])
                ->whereRaw('ABS(decimal_longitude - ?) < 0.0001', [$validated['decimal_longitude']])
                ->first();

            if ($existing) {
                $this->setVote($existing, auth()->user(), 'agree', true);
                // Disagree on all other pending suggestions in this group
                GeorefSuggestion::where('locality_group_id', $simGroup->id)
                    ->where('status', 'pending')
                    ->where('id', '!=', $existing->id)
                    ->get()
                    ->each(fn($other) => $this->setVote($other, auth()->user(), 'disagree', true));
                $simGroup->recalculateCounters();
                continue;
            }

            GeorefSuggestion::where('locality_group_id', $simGroup->id)
                ->where('user_id', auth()->id())
                ->where('status', 'pending')
                ->delete();

            $simSuggestion = GeorefSuggestion::create([
                'locality_group_id'        => $simGroup->id,
                'locality_group_hash'      => $simGroup->group_hash,
                'occurrence_id'            => $simGroup->occurrences()->first()?->id,
                'user_id'                  => auth()->id(),
                'decimal_latitude'         => $validated['decimal_latitude'],
                'decimal_longitude'        => $validated['decimal_longitude'],
                'geodetic_datum'           => 'epsg:4326',
                'coordinate_uncertainty_m' => $validated['coordinate_uncertainty_m'] ?? null,
                'georeference_remarks'     => $validated['georeference_remarks'] ?? null,
                'georeference_protocol'    => self::GEOREFERENCE_PROTOCOL,
                'georeference_sources'     => 'georeference.it',
                'status'                   => 'pending',
                'total_points'             => 0,
                'georeferenced_date'       => now(),
            ]);

            $this->setVote($simSuggestion, auth()->user(), 'agree', false);

            // Disagree on all other existing pending suggestions in this group
            GeorefSuggestion::where('locality_group_id', $simGroup->id)
                ->where('status', 'pending')
                ->where('id', '!=', $simSuggestion->id)
                ->get()
                ->each(fn($other) => $this->setVote($other, auth()->user(), 'disagree', true));

            $simGroup->occurrences()
                ->whereIn('georef_status', ['ungeoreferenced', 'has_suggestion'])
                ->update(['georef_status' => 'has_suggestion']);

            $simGroup->recalculateCounters();
        }

        return response()->json(['success' => true]);

    }

    public function validate(Request $request, GeorefSuggestion $suggestion)
    {
        if (!auth()->check()) {
            return response()->json(['success' => false, 'message' => 'Login required'], 401);
        }

        $validated = $request->validate([
            'vote'                    => 'required|in:agree,disagree,abstain',
            'excluded_occurrence_ids' => 'nullable|array',
            'excluded_occurrence_ids.*' => 'integer',
            'correct_occurrence_ids' => 'nullable|array',
            'correct_occurrence_ids.*' => 'integer',
        ]);

        // Ticked boxes count when agreeing as well; before the vote, which may validate.
        if ($validated['vote'] === 'agree' && $suggestion->status === 'pending') {
            $this->markForCorrection($suggestion->localityGroup, $validated['correct_occurrence_ids'] ?? []);
        }

        if ($suggestion->validations()->where('user_id', auth()->id())->exists()) {
            return response()->json(['success' => false, 'message' => 'Already voted']);
        }

        if ($suggestion->user_id && $suggestion->user_id === auth()->id()) {
            return response()->json(['success' => false, 'message' => 'Cannot validate your own suggestion']);
        }

        $user = auth()->user();
        $validation = $this->applyVote($suggestion, $user, $validated['vote']);

        if ($validated['vote'] === 'agree' && !empty($validated['excluded_occurrence_ids'])) {
            $existing = $suggestion->exclusions()->pluck('occurrence_id')->all();
            $weight = $user->getVoteWeight();
            foreach ($validated['excluded_occurrence_ids'] as $occId) {
                if (!in_array($occId, $existing)) {
                    $suggestion->exclusions()->create([
                        'occurrence_id' => $occId,
                        'validation_id' => $validation->id,
                        'weight'        => $weight,
                    ]);
                }
            }
        }

        return response()->json(['success' => true]);
    }

    // Agree with one suggestion and auto-disagree with all competing ones in the same group.
    // Returns advance=true so the frontend moves to the next group.
    public function agreeWith(Request $request, GeorefSuggestion $suggestion)
    {
        if (!auth()->check()) {
            return response()->json(['success' => false, 'message' => 'Login required'], 401);
        }

        $user = auth()->user();

        if ($suggestion->user_id && $suggestion->user_id === $user->id) {
            return response()->json(['success' => false, 'message' => 'Cannot validate your own suggestion']);
        }

        $validated = $request->validate([
            'excluded_occurrence_ids'   => 'nullable|array',
            'excluded_occurrence_ids.*' => 'integer',
            'correct_occurrence_ids'    => 'nullable|array',
            'correct_occurrence_ids.*'  => 'integer',
        ]);

        // Ticked boxes count when agreeing as well; before the vote, which may validate.
        if ($suggestion->status === 'pending') {
            $this->markForCorrection($suggestion->localityGroup, $validated['correct_occurrence_ids'] ?? []);
        }

        if ($suggestion->validations()->where('user_id', $user->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Already voted']);
        }

        $validation = $this->applyVote($suggestion, $user, 'agree');

        if (!empty($validated['excluded_occurrence_ids'])) {
            $existing = $suggestion->exclusions()->pluck('occurrence_id')->all();
            $weight = $user->getVoteWeight();
            foreach ($validated['excluded_occurrence_ids'] as $occId) {
                if (!in_array($occId, $existing)) {
                    $suggestion->exclusions()->create([
                        'occurrence_id' => $occId,
                        'validation_id' => $validation->id,
                        'weight'        => $weight,
                    ]);
                }
            }
        }

        // Auto-disagree with all other pending suggestions in the same group — including
        // ones the user already voted agree on (setVote flips that vote rather than
        // skipping it, unlike a plain applyVote which would hit the unique constraint).
        $competing = GeorefSuggestion::where('locality_group_id', $suggestion->locality_group_id)
            ->where('id', '!=', $suggestion->id)
            ->where('status', 'pending')
            ->get();

        foreach ($competing as $other) {
            $this->setVote($other, $user, 'disagree');
        }

        return response()->json(['success' => true, 'advance' => true]);
    }

    public function comment(Request $request)
    {
        $validated = $request->validate([
            'locality_group_id' => 'required|exists:locality_groups,id',
            'body'              => 'required|string|max:1000',
        ]);

        $group = LocalityGroup::findOrFail($validated['locality_group_id']);

        $newComment = LocalityGroupComment::create([
            'locality_group_id'   => $validated['locality_group_id'],
            'locality_group_hash' => $group->group_hash,
            'user_id'             => auth()->id(),
            'body'                => $validated['body'],
        ]);
        $newComment->setRelation('user', auth()->user());

        $this->notifyGroupContributors($group, $newComment);

        $comments = LocalityGroupComment::where('locality_group_id', $validated['locality_group_id'])
            ->with('user')->latest()->take(20)->get()
            ->map(fn($c) => [
                'user_name'  => $c->user->public_name ? $c->user->name : 'Hidden contributor',
                'body'       => $c->body,
                'created_at' => $c->created_at->diffForHumans(),
            ]);

        return response()->json(['success' => true, 'comments' => $comments]);
    }

    private function notifyGroupContributors(LocalityGroup $group, LocalityGroupComment $comment): void
    {
        $currentUserId = auth()->id();

        $suggesterIds = GeorefSuggestion::where('locality_group_id', $group->id)
            ->pluck('user_id');

        $validatorIds = GeorefValidation::whereIn(
            'suggestion_id',
            GeorefSuggestion::where('locality_group_id', $group->id)->pluck('id')
        )->pluck('user_id');

        $commenterIds = LocalityGroupComment::where('locality_group_id', $group->id)
            ->pluck('user_id');

        $recipientIds = $suggesterIds
            ->merge($validatorIds)
            ->merge($commenterIds)
            ->unique()
            ->filter(fn($id) => $id && $id !== $currentUserId);

        // The bell notifies every participant; the e-mail below stays opt-in.
        Notifier::comment($group, $comment, $recipientIds->values()->all());

        User::whereIn('id', $recipientIds)
            ->where('email_notifications', true)
            ->withDeliverableEmail()
            ->get()
            ->each(fn($user) => Mail::to($user->email)->queue(new CommentNotification($comment, $group)));
    }

    public function detectLocation(Request $request): \Illuminate\Http\JsonResponse
    {
        $ip = $request->ip();

        if (in_array($ip, ['127.0.0.1', '::1'])) {
            return response()->json([
                'city'         => 'Coimbra',
                'region'       => 'Centro',
                'country'      => 'Portugal',
                'country_code' => 'PT',
                'lat'          => 40.2033,
                'lon'          => -8.4103,
            ]);
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(3)
                ->get("http://ip-api.com/json/{$ip}?fields=status,country,countryCode,region,regionName,city,lat,lon");

            $data = $response->json();

            if (($data['status'] ?? '') === 'success') {
                return response()->json([
                    'city'         => $data['city']       ?? null,
                    'region'       => $data['regionName'] ?? null,
                    'country'      => $data['country']    ?? null,
                    'country_code' => $data['countryCode']?? null,
                    'lat'          => $data['lat']         ?? null,
                    'lon'          => $data['lon']         ?? null,
                ]);
            }
        } catch (\Exception $e) {
            // Fail silently
        }

        return response()->json([]);
    }

// Suggestions for the "Focus area" input — administrative areas only (municipality,
// county, state/province), not individual locality descriptions. The old
// searchLocality() endpoint ran a fulltext MATCH over locality_groups on every
// keystroke, which got slow/blocked during heavy writes to that same table (e.g. the
// monthly GBIF import). This filters an in-memory list built once (cached a day),
// so typing never touches the database.
public function searchFocusAreas(Request $request): \Illuminate\Http\JsonResponse
{
    $q = trim(mb_strtolower($request->get('q', '')));
    if (strlen($q) < 2) {
        return response()->json([]);
    }

    $areas = $this->rememberWithLock('georef:focus-areas', now()->addDay(), function () {
        $rows = LocalityGroup::where('occurrence_count', '>', 0)
            ->whereNull('deleted_at')
            ->where(function ($sub) {
                $sub->where('ungeoreferenced_count', '>', 0)
                    ->orWhere('pending_count', '>', 0);
            })
            ->selectRaw('municipality, county, state_province, country_code, SUM(occurrence_count) as occ')
            ->whereRaw("(municipality != '' OR county != '' OR state_province != '')")
            ->groupBy('municipality', 'county', 'state_province', 'country_code')
            ->get();

        $areas = [];
        foreach ($rows as $r) {
            foreach (['municipality', 'county', 'state_province'] as $field) {
                $name = trim((string) $r->$field);
                if ($name === '') continue;
                $key = mb_strtolower($name) . '|' . $r->country_code;
                $areas[$key]['label']   = implode(', ', array_filter([$name, $r->country_code]));
                $areas[$key]['name']    = $name;
                $areas[$key]['country'] = $r->country_code;
                $areas[$key]['occ']     = ($areas[$key]['occ'] ?? 0) + $r->occ;
            }
        }

        return array_values($areas);
    }, []);

    $matches = array_filter($areas, fn($a) => str_contains(mb_strtolower($a['name']), $q));
    usort($matches, fn($a, $b) => $b['occ'] <=> $a['occ']);

    return response()->json(array_slice(array_values($matches), 0, 8));
}

// Cache::remember() alone recomputes inline whenever the TTL expires — fine for a cheap
// query, but locality_groups grew to tens of millions of rows, and this GROUP BY was
// observed taking 280+ seconds. Two concurrent focus-input keystrokes hitting the same
// expired cache both ran it in full, in parallel — the same stampede pattern fixed for
// Impact/Stats earlier, just discovered here later once the table grew.
private function rememberWithLock(string $key, \Illuminate\Support\Carbon $ttl, \Closure $compute, $emptyFallback)
{
    $dataKey = $key . ':data';
    $cached  = Cache::get($dataKey);

    if ($cached === null) {
        $lock = Cache::lock($key . ':lock', 600);
        if ($lock->get()) {
            try {
                $cached = $compute();
                Cache::put($dataKey, $cached, $ttl);
            } finally {
                $lock->release();
            }
        } else {
            try {
                $lock->block(10);
                $lock->release();
            } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
                // Still running after 10s — fall through to the safe default below.
            }
            $cached = Cache::get($dataKey);
        }
    }

    return $cached ?? $emptyFallback;
}

public function searchLocality(Request $request): \Illuminate\Http\JsonResponse
{
    $q = trim($request->get('q', ''));

    if (strlen($q) < 2) {
        return response()->json([]);
    }

    // Detect country name at end of query (e.g. "Pombal, Portugal") and convert to ISO2
    $countryCode = null;
    $searchQ = $q;
    $countryMap = $this->countryNameToIso2();
    foreach ($countryMap as $name => $iso2) {
        if (preg_match('/,?\s*' . preg_quote($name, '/') . '\s*$/i', $q)) {
            $countryCode = $iso2;
            $searchQ = trim(preg_replace('/,?\s*' . preg_quote($name, '/') . '\s*$/i', '', $q));
            break;
        }
    }

    $query = LocalityGroup::where('occurrence_count', '>', 0)
        ->where(function ($sub) {
            $sub->where('ungeoreferenced_count', '>', 0)
                ->orWhere('pending_count', '>', 0);
        });

    if ($countryCode) {
        $query->where('country_code', $countryCode);
    }

    if (strlen($searchQ) >= 2) {
        $query->whereRaw('MATCH(locality_string) AGAINST(? IN BOOLEAN MODE)', [$searchQ])
              ->orderByRaw('MATCH(locality_string) AGAINST(? IN BOOLEAN MODE) DESC', [$searchQ]);
    } else {
        $query->orderBy('occurrence_count', 'desc');
    }

    $results = $query->limit(8)
        ->get(['id', 'verbatim_locality', 'municipality', 'county',
               'state_province', 'country_code', 'occurrence_count',
               'pending_count', 'validated_count'])
        ->map(fn($g) => [
            'type'             => 'local',
            'id'               => $g->id,
            'label'            => implode(', ', array_filter([
                $g->verbatim_locality, $g->municipality,
                $g->county, $g->state_province, $g->country_code,
            ])),
            'occurrence_count' => $g->occurrence_count,
            'pending'          => $g->pending_count,
            'validated'        => $g->validated_count,
        ]);

    // If no local results, fetch from GBIF in background
    if ($results->isEmpty()) {
        \App\Jobs\FetchGbifByLocality::dispatch($q);
    }

    return response()->json($results);
}

// Search already-georeferenced locality groups by free text, for use alongside Nominatim
// results when finding coordinates for a not-yet-georeferenced locality. Full-text only —
// can't compare against the current group's centroid because it has no coordinates yet.
public function searchGeoreferencedLocalities(Request $request): \Illuminate\Http\JsonResponse
{
    $q = trim($request->get('q', ''));
    $excludeGroupId = $request->integer('exclude_group_id') ?: null;
    $offset = max(0, $request->integer('offset', 0));
    $perPage = 8;
    $mine = $request->boolean('mine') && auth()->check();

    if (strlen($q) < 3) {
        return response()->json(['results' => [], 'has_more' => false]);
    }

    // Strip all punctuation, not just MySQL's boolean-mode operator characters. A
    // leftover ":" or "," glued to a word (e.g. "PT:") makes a "+PT:*" mandatory term
    // that can never match anything — the index never stores punctuation — which
    // silently zeroes out the AND search and falls back to a much looser OR match.
    $ftQuery = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $q));
    $ftQuery = trim(preg_replace('/\s+/', ' ', $ftQuery));
    if ($ftQuery === '') {
        return response()->json(['results' => [], 'has_more' => false]);
    }

    // Pool size grows with the requested offset so "load more" can keep going deeper
    // into the relevance ranking instead of being capped at a fixed pool.
    $poolSize = max(40, $offset + $perPage + 10);

    // Short-lived cache (not the 1h it had before). Removing it entirely turned out to
    // cost 300+ seconds per query in production — the whereHas EXISTS filters combined
    // with fulltext relevance ordering are expensive over the full corpus. A 60s window
    // is short enough that a locality georeferenced moments ago still shows up almost
    // immediately, while absorbing repeat hits on the same term.
    $cacheKey = 'georef:search-geo-loc:' . md5(mb_strtolower($ftQuery) . ':' . $poolSize)
        . ($mine ? ':mine:' . auth()->id() : '');
    $failKey = $cacheKey . ':timeout';
    if (!$mine && \Illuminate\Support\Facades\Cache::has($failKey)) {
        return response()->json(['error' => 'busy'], 503);
    }

    try {
    $candidates = \Illuminate\Support\Facades\Cache::remember($cacheKey, 60, function () use ($ftQuery, $poolSize, $mine) {
        $fetchGroups = function (string $booleanQuery) use ($poolSize) {
            // The FTS index (type: fulltext in EXPLAIN) is organized by search term, not by
            // row order, so MySQL always has to collect every matching row before it can
            // filter/sort by anything else — a common term can match thousands of groups,
            // all of which get sorted before the outer LIMIT even applies. Bounding the raw
            // fulltext match itself first (inner LIMIT, no ORDER BY needed there — it's just
            // a candidate cap) keeps that cost fixed regardless of how common the term is.
            // Same "may miss an edge-case match beyond the cap" tradeoff already accepted
            // for the dataset/country candidate pools elsewhere in this controller — still
            // filtered/sorted for real below, just over a bounded pool instead of the full
            // match set. Observed cutting a 180+ second search to sub-second.
            $ftCandidateCap = max(2000, $poolSize * 20);

            // The heaviest query in the app: at most two at a time, and none queue up behind them
            // (they get a 503 the page reports as "Search failed") — a burst of searches, or a
            // crawler, otherwise fills the database and takes every other page down with it.
            $slot = null;
            for ($i = 0; $i < 2 && !$slot; $i++) {
                $lock = \Illuminate\Support\Facades\Cache::lock('georef:search-geo-loc:heavy:' . $i, 30);
                if ($lock->get()) {
                    $slot = $lock;
                }
            }
            if (!$slot) {
                abort(response()->json(['error' => 'busy'], 503));
            }

            try {
            DB::statement('SET SESSION max_statement_time = 15');
            $rows = DB::select("
                SELECT id, verbatim_locality, municipality, county, state_province, country_code, occurrence_count, updated_at
                FROM (
                    SELECT id, verbatim_locality, municipality, county, state_province, country_code, occurrence_count, updated_at,
                           has_suggestion_count, validated_count, conflicted_count, gbif_georeferenced_count
                    FROM locality_groups
                    WHERE MATCH(locality_string) AGAINST(? IN BOOLEAN MODE)
                        AND deleted_at IS NULL
                    LIMIT ?
                ) t
                -- Was whereHas('suggestions', ...)->orWhereHas('occurrences', ...) — two
                -- correlated EXISTS subqueries evaluated per fulltext-matched row, the
                -- actual source of the '300+ seconds without a cache' cost mentioned below.
                -- These counters are already maintained per-group by recalculateCounters()
                -- on every submit/validate/vote (same columns RefreshImpactCounts sums for
                -- the Stats page), so this is a plain indexed-free integer comparison
                -- instead — no subquery at all.
                WHERE (has_suggestion_count > 0 OR validated_count > 0 OR conflicted_count > 0 OR gbif_georeferenced_count > 0)
                -- updated_at is a plain physical column ('Using filesort' only) — ordering
                -- by MATCH() AGAINST() relevance instead was tried and EXPLAIN showed it
                -- also needs 'Using temporary' to materialize the scores before sorting,
                -- structurally heavier, not lighter. Most-recently-georeferenced first;
                -- updated_at is touched by recalculateCounters() on every submit/validate/vote.
                ORDER BY updated_at DESC
                LIMIT ?
            ", [$booleanQuery, $ftCandidateCap, $poolSize]);
            } finally {
                $slot->release();
            }

            return collect($rows);
        };

        // Require every significant word to match (AND), so a query with several
        // distinctive words isn't drowned out by a single common one (e.g. "Coimbra").
        // Only fall back to a looser OR search when there's a single token — with 2+
        // tokens, OR degrades into "any word matches", which surfaced the same generic,
        // unrelated top-relevance rows for every failed search instead of no results.
        $tokens = array_values(array_filter(preg_split('/\s+/', $ftQuery), fn($t) => mb_strlen($t) >= 3));

        if ($mine) {
            // "Only me" starts from the person's own suggestions (an indexed lookup, a few
            // thousand rows at most) and checks the words on those groups, instead of running
            // the corpus-wide fulltext search below and discarding everything that isn't theirs
            // afterwards — which took 20+ s and timed out. The words are letters/digits only
            // (punctuation was stripped above), so they are safe inside LIKE.
            $own = DB::table('georef_suggestions as s')
                ->join('locality_groups as g', 'g.id', '=', 's.locality_group_id')
                ->where('s.user_id', auth()->id())
                ->where('s.status', '!=', 'rejected')
                ->whereNull('g.deleted_at');
            foreach ($tokens ?: [$ftQuery] as $token) {
                $own->where('g.locality_string', 'like', '%' . $token . '%');
            }
            $groups = $own
                ->select('g.id', 'g.verbatim_locality', 'g.municipality', 'g.county', 'g.state_province', 'g.country_code', 'g.occurrence_count', 'g.updated_at')
                ->distinct()
                ->orderByDesc('g.updated_at')
                ->limit($poolSize)
                ->get();
        } else {
            // Whole words, with the prefix wildcard only on the last one (the word still being
            // typed): expanding every word to a prefix makes the fulltext index walk each word's
            // whole prefix range, measurably slower on common words.
            $lastIndex = count($tokens) - 1;
            $andQuery = implode(' ', array_map(
                fn($t, $i) => '+' . $t . ($i === $lastIndex ? '*' : ''),
                $tokens, array_keys($tokens)
            ));

            $groups = $andQuery !== '' ? $fetchGroups($andQuery) : collect();
            if ($groups->isEmpty() && count($tokens) <= 1) {
                $groups = $fetchGroups($ftQuery);
            }
        }

        if ($groups->isEmpty()) {
            return [];
        }

        // Pick one representative suggestion per group — no averaging across suggestions,
        // since a group can genuinely hold several distinct real-world coordinates (that's
        // exactly what "inconsistent" groups are). Prefer validated, then highest vote total.
        $suggestionsByGroup = GeorefSuggestion::whereIn('locality_group_id', $groups->pluck('id'))
            ->where('status', '!=', 'rejected')
            ->when($mine, fn($q) => $q->where('user_id', auth()->id()))
            ->get(['locality_group_id', 'decimal_latitude', 'decimal_longitude', 'coordinate_uncertainty_m', 'status', 'total_points', 'georeference_remarks'])
            ->groupBy('locality_group_id');

        $bestSuggestion = $suggestionsByGroup->map(function ($rows) {
            return $rows->sortByDesc(fn($r) => [$r->status === 'validated' ? 1 : 0, $r->total_points])->first();
        });
        $suggestionCounts = $suggestionsByGroup->map(fn($rows) => [
            'suggestion_count' => $rows->count(),
            'validated_count'  => $rows->where('status', 'validated')->count(),
        ]);

        // Fallback for groups with no suggestion at all (fully GBIF-georeferenced groups
        // never get an auto-suggestion — see GbifService::createAutoSuggestions). Group the
        // raw occurrence coordinates by *exact* match and take the largest cluster, same
        // logic the "already georeferenced" occurrence list itself uses for display.
        // Never populated for 'mine' — GBIF-provided coordinates were never submitted by
        // any platform user, so they can't ever be "georeferenced by me".
        $gbifOccByGroup = $mine ? collect() : Occurrence::whereIn('locality_group_id', $groups->pluck('id'))
            ->where('georef_status', 'gbif_georeferenced')
            ->whereNotNull('gbif_decimal_latitude')->whereNotNull('gbif_decimal_longitude')
            ->get(['locality_group_id', 'gbif_decimal_latitude', 'gbif_decimal_longitude', 'gbif_coordinate_uncertainty_m'])
            ->groupBy('locality_group_id');

        $bestGbifCluster = $gbifOccByGroup->map(function ($rows) {
            return $rows->groupBy(fn($o) => round($o->gbif_decimal_latitude, 6) . ',' . round($o->gbif_decimal_longitude, 6))
                ->sortByDesc(fn($cluster) => $cluster->count())
                ->first();
        });

        return $groups->map(function ($g) use ($bestSuggestion, $suggestionCounts, $bestGbifCluster) {
            $displayName = implode(', ', array_filter([
                $g->verbatim_locality, $g->municipality, $g->county, $g->state_province, $g->country_code,
            ]));

            $s = $bestSuggestion->get($g->id);
            if ($s) {
                $counts = $suggestionCounts->get($g->id);
                return [
                    'source'           => 'occurrence',
                    'locality_group_id' => $g->id,
                    'display_name'     => $displayName,
                    'lat'              => (float) $s->decimal_latitude,
                    'lon'              => (float) $s->decimal_longitude,
                    'uncertainty_m'    => $s->coordinate_uncertainty_m ? round($s->coordinate_uncertainty_m) : null,
                    'occurrence_count' => $g->occurrence_count,
                    'suggestion_count' => $counts['suggestion_count'],
                    'validated_count'  => $counts['validated_count'],
                    'remarks'          => $s->georeference_remarks,
                ];
            }

            $cluster = $bestGbifCluster->get($g->id);
            if ($cluster) {
                return [
                    'source'           => 'gbif',
                    'locality_group_id' => $g->id,
                    'display_name'     => $displayName,
                    'lat'              => (float) $cluster->first()->gbif_decimal_latitude,
                    'lon'              => (float) $cluster->first()->gbif_decimal_longitude,
                    'uncertainty_m'    => $cluster->max('gbif_coordinate_uncertainty_m') ? round($cluster->max('gbif_coordinate_uncertainty_m')) : null,
                    'occurrence_count' => $g->occurrence_count,
                    'suggestion_count' => 0,
                    'validated_count'  => 0,
                ];
            }

            return null;
        })->filter()->values()->all();
    });
    } catch (\Illuminate\Database\QueryException $e) {
        // max_statement_time exceeded (the fulltext match over locality_groups is heavy when the
        // database is busy): a clean 503 the page reports as "Search failed", not a 500 stack trace.
        if (($e->errorInfo[1] ?? null) === 1969) {
            // Same words again within two minutes would just time out again.
            \Illuminate\Support\Facades\Cache::put($failKey, true, now()->addMinutes(2));
            return response()->json(['error' => 'busy'], 503);
        }
        throw $e;
    }

    $filtered = collect($candidates)
        ->reject(fn($r) => $excludeGroupId && $r['locality_group_id'] === $excludeGroupId)
        ->values();

    $page = $filtered->slice($offset, $perPage)->values();

    return response()->json([
        'results'  => $page,
        'has_more' => $offset + $perPage < $filtered->count(),
    ]);
}

private function countryNameToIso2(): array
{
    return [
        'Afghanistan' => 'AF', 'Albania' => 'AL', 'Algeria' => 'DZ', 'Angola' => 'AO',
        'Argentina' => 'AR', 'Australia' => 'AU', 'Austria' => 'AT', 'Belgium' => 'BE',
        'Bolivia' => 'BO', 'Brazil' => 'BR', 'Brasil' => 'BR', 'Bulgaria' => 'BG',
        'Canada' => 'CA', 'Chile' => 'CL', 'China' => 'CN', 'Colombia' => 'CO',
        'Costa Rica' => 'CR', 'Croatia' => 'HR', 'Cuba' => 'CU', 'Czech Republic' => 'CZ',
        'Czechia' => 'CZ', 'Denmark' => 'DK', 'Ecuador' => 'EC', 'Egypt' => 'EG',
        'Ethiopia' => 'ET', 'Finland' => 'FI', 'France' => 'FR', 'Germany' => 'DE',
        'Ghana' => 'GH', 'Greece' => 'GR', 'Guatemala' => 'GT', 'Honduras' => 'HN',
        'Hungary' => 'HU', 'India' => 'IN', 'Indonesia' => 'ID', 'Iran' => 'IR',
        'Iraq' => 'IQ', 'Ireland' => 'IE', 'Israel' => 'IL', 'Italy' => 'IT',
        'Japan' => 'JP', 'Kenya' => 'KE', 'Madagascar' => 'MG', 'Malaysia' => 'MY',
        'Mexico' => 'MX', 'Morocco' => 'MA', 'Mozambique' => 'MZ', 'Netherlands' => 'NL',
        'New Zealand' => 'NZ', 'Nicaragua' => 'NI', 'Nigeria' => 'NG', 'Norway' => 'NO',
        'Pakistan' => 'PK', 'Panama' => 'PA', 'Paraguay' => 'PY', 'Peru' => 'PE',
        'Philippines' => 'PH', 'Poland' => 'PL', 'Portugal' => 'PT', 'Romania' => 'RO',
        'Russia' => 'RU', 'Saudi Arabia' => 'SA', 'Senegal' => 'SN', 'Slovakia' => 'SK',
        'Slovenia' => 'SI', 'South Africa' => 'ZA', 'Spain' => 'ES', 'Sweden' => 'SE',
        'Switzerland' => 'CH', 'Taiwan' => 'TW', 'Tanzania' => 'TZ', 'Thailand' => 'TH',
        'Turkey' => 'TR', 'Uganda' => 'UG', 'Ukraine' => 'UA', 'United Kingdom' => 'GB',
        'United States' => 'US', 'USA' => 'US', 'Uruguay' => 'UY', 'Venezuela' => 'VE',
        'Vietnam' => 'VN', 'Zimbabwe' => 'ZW',
    ];
}

    public function iiifProxy(Request $request): \Illuminate\Http\Response|\Illuminate\Http\JsonResponse
    {
        $url = $request->get('url');
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json(['error' => 'Invalid URL'], 400);
        }
        if (!str_starts_with($url, 'https://')) {
            return response()->json(['error' => 'HTTPS only'], 400);
        }
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_HTTPHEADER     => ['Accept: application/json, application/ld+json'],
                CURLOPT_USERAGENT      => 'georeference.it/1.0',
            ]);
            $body   = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!$body || $status >= 400) {
                return response()->json(['error' => 'Upstream error'], 502);
            }
            return response($body, 200)->header('Content-Type', 'application/json')
                                       ->header('Access-Control-Allow-Origin', '*');
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Proxy error'], 502);
        }
    }

    private function applyVote(GeorefSuggestion $suggestion, $user, string $vote, bool $logActivity = true): GeorefValidation
    {
        $weight = $user->getVoteWeight();

        $validation = GeorefValidation::create([
            'suggestion_id'  => $suggestion->id,
            'user_id'        => $user->id,
            'vote'           => $vote,
            'points_awarded' => $vote === 'agree' ? $weight : -$weight,
        ]);

        // $logActivity false = a vote cast on the user's behalf (e.g. the automatic agree on
        // their own submission), not something the author should be told about.
        if ($logActivity) {
            Notifier::vote($suggestion, $user, $vote);
        }

        // Log validation — skip auto-agree on own submission (suggestion owner == voter)
        if ($logActivity && $suggestion->user_id !== $user->id) {
            $group = $suggestion->localityGroup;
            $locationLabel = $group ? (trim(implode(', ', array_filter([$group->verbatim_locality, $group->municipality, $group->county]))) ?: $group->locality_string) : null;
            DB::table('activity_log')->insert([
                'type'             => 'validation_' . $vote,
                'source'           => 'user',
                'user_id'          => $user->id,
                'locality_group_id'=> $suggestion->locality_group_id,
                'occ_count'        => 1,
                'lat'              => $suggestion->decimal_latitude,
                'lng'              => $suggestion->decimal_longitude,
                'uncertainty_m'       => $suggestion->coordinate_uncertainty_m,
                'suggestion_user_id'  => $suggestion->user_id,
                'suggestion_source'   => $suggestion->user_id !== null ? 'user'
                    : (in_array($suggestion->georeference_sources, ['GBIF', 'GBIF_CONSISTENCY_CHECK'], true) ? 'system' : 'anonymous'),
                'country_code'        => $group?->country_code,
                'location_label'     => $locationLabel ?: null,
                'created_at'         => now(),
            ]);
        }

        if ($vote === 'agree') {
            $suggestion->increment('total_points', $weight);
            $suggestion->refresh();

            $threshold = (int) PlatformSetting::get('validation_threshold', 60);
            if ($suggestion->total_points >= $threshold) {
                $this->validateSuggestion($suggestion);
            }
        } elseif ($vote === 'disagree') {
            $suggestion->decrement('total_points', $weight);
            $suggestion->refresh();

            $conflictThreshold = (int) PlatformSetting::get('conflict_threshold', -60);
            if ($suggestion->total_points <= $conflictThreshold) {
                $this->conflictSuggestion($suggestion);
            }
        }

        return $validation;
    }

    // Like applyVote(), but safe to call when the user may already have a vote on this
    // suggestion — flips it instead of trying a second INSERT (which would violate the
    // suggestion_id+user_id unique index). Needed anywhere a user's action implies they no
    // longer stand by an earlier "agree" on a competing suggestion in the same group — e.g.
    // submitting their own new coordinates, or agreeing with a different suggestion.
    private function setVote(GeorefSuggestion $suggestion, $user, string $vote, bool $logActivity = true): GeorefValidation
    {
        $existing = $suggestion->validations()->where('user_id', $user->id)->first();

        if (!$existing) {
            return $this->applyVote($suggestion, $user, $vote, $logActivity);
        }

        if ($existing->vote === $vote) {
            return $existing;
        }

        $weight    = $user->getVoteWeight();
        $oldPoints = $existing->points_awarded;
        $newPoints = $vote === 'agree' ? $weight : -$weight;

        $existing->update(['vote' => $vote, 'points_awarded' => $newPoints]);
        $suggestion->increment('total_points', $newPoints - $oldPoints);
        $suggestion->refresh();

        if ($logActivity) {
            Notifier::vote($suggestion, $user, $vote);
        }

        if ($vote === 'agree') {
            $threshold = (int) PlatformSetting::get('validation_threshold', 60);
            if ($suggestion->total_points >= $threshold) {
                $this->validateSuggestion($suggestion);
            }
        } elseif ($vote === 'disagree') {
            $conflictThreshold = (int) PlatformSetting::get('conflict_threshold', -60);
            if ($suggestion->total_points <= $conflictThreshold) {
                $this->conflictSuggestion($suggestion);
            }
        }

        return $existing;
    }

    private function conflictSuggestion(GeorefSuggestion $suggestion): void
    {
        // 'rejected', not 'conflicted': georef_suggestions.status is an enum without
        // 'conflicted' (that is an occurrence georef_status), so the update failed with
        // "Data truncated" — a 500 after the vote and points were already saved, leaving the
        // suggestion stuck as pending at the threshold.
        $suggestion->update(['status' => 'rejected']);

        // The occurrences only lose their "has a suggestion" state when no other suggestion
        // in the group is still pending — otherwise rejecting one of two competing
        // suggestions also hid the surviving one from the validation queue.
        $othersPending = GeorefSuggestion::where('locality_group_id', $suggestion->locality_group_id)
            ->where('status', 'pending')
            ->where('id', '!=', $suggestion->id)
            ->exists();

        if (!$othersPending) {
            $this->releaseSuggestedOccurrences($suggestion->localityGroup);
        }

        $suggestion->localityGroup->recalculateCounters();

        Notifier::suggestionOutcome($suggestion, 'suggestion_conflicted');
    }

    private function validateSuggestion(GeorefSuggestion $suggestion): void
    {
        $suggestion->update(['status' => 'validated']);

        // Weighted majority exclusion: exclude occurrence if exclude_weight > total_agree_weight / 2
        $totalAgreeWeight = $suggestion->total_points; // already desnormalized
        $excludedIds = [];

        if ($totalAgreeWeight > 0) {
            $excludeWeights = $suggestion->exclusions()
                ->selectRaw('occurrence_id, SUM(weight) as exclude_weight')
                ->groupBy('occurrence_id')
                ->pluck('exclude_weight', 'occurrence_id')
                ->toArray();

            foreach ($excludeWeights as $occId => $excludeWeight) {
                if ($excludeWeight * 2 > $totalAgreeWeight) {
                    $excludedIds[] = $occId;
                }
            }
        }

        // Only records waiting for coordinates: those without any, and those ticked for
        // correction ('has_suggestion'). See markForCorrection().
        $suggestion->localityGroup->occurrences()
            ->whereNotIn('id', $excludedIds)
            ->where(fn($q) => $q->whereIn('georef_status', ['has_suggestion', 'conflicted'])
                ->orWhere(fn($q) => $q->where('georef_status', 'ungeoreferenced')->whereNull('gbif_decimal_latitude')))
            ->update(['georef_status' => 'validated']);

        if ($suggestion->georeference_sources === 'GBIF_CONSISTENCY_CHECK') {
            $suggestion->localityGroup->update(['consistency_status' => 'resolved']);
        }

        $suggestion->localityGroup->recalculateCounters();

        if ($suggestion->user_id) {
            Notifier::suggestionOutcome($suggestion, 'suggestion_validated');

            $submitter = $suggestion->user;
            $submitter->increment('total_validated');
            $submitter->updateLevel();

            $submitter->refresh();
            if ($submitter->wasChanged('user_level_id')) {
                $submitter->notifications()->create([
                    'type' => 'level_up',
                    'data' => [
                        'message' => __('Congratulations! You reached level: ') . $submitter->userLevel->name,
                        'level'   => $submitter->userLevel->name,
                    ],
                ]);
            } else {
                // Notify at 50% progress toward next level
                $nextLevel = \App\Models\UserLevel::where('min_validated', '>', $submitter->userLevel->min_validated)
                    ->orderBy('min_validated')->first();
                if ($nextLevel) {
                    $range    = $nextLevel->min_validated - $submitter->userLevel->min_validated;
                    $progress = $submitter->total_validated - $submitter->userLevel->min_validated;
                    $remaining = $nextLevel->min_validated - $submitter->total_validated;
                    if ($range > 0 && $progress === intval($range / 2)) {
                        $submitter->notifications()->create([
                            'type' => 'progress',
                            'data' => [
                                'message' => "Halfway to {$nextLevel->name}! {$remaining} more validated georeferences to go.",
                                'level'   => $nextLevel->name,
                            ],
                        ]);
                    }
                }
            }
        }
    }

public function dismissSystemSuggestions(Request $request, \App\Models\LocalityGroup $group): \Illuminate\Http\JsonResponse
{
    // Only dismiss if ALL pending suggestions are system-generated (user_id IS NULL)
    $pendingHuman = $group->suggestions()
        ->where('status', 'pending')
        ->whereNotNull('user_id')
        ->count();

    if ($pendingHuman > 0) {
        return response()->json(['error' => 'Human suggestions exist — cannot dismiss.'], 422);
    }

    // Reject all pending system suggestions
    $group->suggestions()
        ->where('status', 'pending')
        ->whereNull('user_id')
        ->update(['status' => 'rejected']);

    // Mark occurrences as gbif_reviewed (coordinates confirmed as-is)
    $group->occurrences()
        ->where('georef_status', 'gbif_georeferenced')
        ->update(['georef_status' => 'gbif_reviewed']);

    // Update group counters
    $group->pending_count = 0;
    $group->save();

    return response()->json(['success' => true]);
}

public function destroySuggestion(Request $request, GeorefSuggestion $suggestion): \Illuminate\Http\JsonResponse
{
    if ($suggestion->user_id !== auth()->id()) {
        return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
    }

    $group = $suggestion->localityGroup;

    // Remove the orphaned activity feed entries this suggestion created (creation + any
    // agree/disagree votes referencing it) — there's no FK, so match on the fields
    // logged at creation time.
    DB::table('activity_log')
        ->where('locality_group_id', $suggestion->locality_group_id)
        ->where(function ($q) use ($suggestion) {
            $q->where('user_id', $suggestion->user_id)
              ->orWhere('suggestion_user_id', $suggestion->user_id);
        })
        ->where('lat', $suggestion->decimal_latitude)
        ->where('lng', $suggestion->decimal_longitude)
        ->delete();

    $suggestion->validations()->delete();
    $suggestion->exclusions()->delete();
    $suggestion->delete();

    if ($group) {
        $remainingPending = $group->suggestions()->where('status', 'pending')->count();
        if ($remainingPending === 0) {
            $this->releaseSuggestedOccurrences($group);
        }
        $group->pending_count   = $remainingPending;
        $group->validated_count = $group->suggestions()->where('status', 'validated')->count();
        $group->save();
    }

    return response()->json(['success' => true]);
}

public function revokeValidation(Request $request, GeorefValidation $validation): \Illuminate\Http\JsonResponse
{
    if ($validation->user_id !== auth()->id()) {
        return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
    }

    $suggestion = $validation->suggestion;
    $points = $validation->points_awarded ?? 0;
    $vote   = $validation->vote;

    $validation->delete();

    // Reverse the points on the suggestion
    if ($suggestion) {
        $suggestion->total_points -= ($vote === 'agree' ? $points : -$points);
        $suggestion->save();
    }

    return response()->json(['success' => true]);
}

public function findByGbifKey(Request $request, string $key): \Illuminate\Http\JsonResponse
{
    // Accept full GBIF URLs: extract numeric key
    if (preg_match('/(\d{6,})/', $key, $m)) {
        $key = $m[1];
    }

    $occurrence = \App\Models\Occurrence::where('gbif_occurrence_key', $key)
        ->whereNotNull('locality_group_id')
        ->first(['locality_group_id']);

    if (!$occurrence) {
        // Published on GBIF after the last monthly import? Then bring it in now, so the person
        // (or Expeditia / the browser extension linking here) can georeference it straight away.
        $occurrence = $this->importFromGbifOnDemand($key);
        if ($occurrence instanceof \Illuminate\Http\JsonResponse) {
            return $occurrence;
        }
    }

    if (!$occurrence || !$occurrence->locality_group_id) {
        return response()->json(['error' => 'Occurrence not found. It may not have been imported yet.'], 404);
    }

    $group = LocalityGroup::findOrFail($occurrence->locality_group_id);
    return response()->json($this->groupData($group));
}

// A miss in findByGbifKey() is the only thing that reaches GBIF, and only for a record that is
// really a preserved/fossil specimen there (the monthly import's own criterion). Limited per
// visitor, with "no such record" remembered for a while, so the endpoint cannot be used to make
// the server hammer GBIF.
private function importFromGbifOnDemand(string $key): \App\Models\Occurrence|\Illuminate\Http\JsonResponse|null
{
    if (!ctype_digit($key)) {
        return null;
    }

    $missKey = 'gbif_ensure_miss:' . $key;
    if (Cache::has($missKey)) {
        return null;
    }

    $limiterKey = 'gbif-ensure:' . (auth()->id() ?? request()->ip());
    if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limiterKey, 12)) {
        return response()->json(['error' => 'Too many lookups. Please try again in a minute.'], 429);
    }
    \Illuminate\Support\Facades\RateLimiter::hit($limiterKey, 60);

    try {
        $gbif   = app(\App\Services\GbifService::class);
        $result = $gbif->ensureOccurrence($key);
    } catch (\Throwable $e) {
        report($e);
        return response()->json(['error' => 'GBIF could not be reached. Please try again shortly.'], 503);
    }

    if (!$result) {
        Cache::put($missKey, true, now()->addMinutes(10));
        return null;
    }

    // First record of a dataset we don't hold at all: bring the rest of it in the background,
    // so working through an expedition doesn't cost a round trip to GBIF per record.
    if ($result['created'] && !$result['datasetWasKnown'] && $result['occurrence']->dataset_key) {
        \App\Jobs\ImportGbifDataset::dispatch($result['occurrence']->dataset_key);
    }

    return $result['occurrence'];
}

public function sync(Request $request): \Illuminate\Http\JsonResponse
{
    $country = $request->get('country', 'PT');
    
    \App\Jobs\SyncGbifByCountry::dispatch($country);
    
    return response()->json([
        'message' => __('Sync started for ') . $country . __('. Results will appear shortly.'),
    ]);
}
}