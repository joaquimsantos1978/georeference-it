<?php

namespace App\Http\Controllers;

use App\Models\LocalityGroup;
use App\Support\CountsWithStaleWhileRevalidate;
use Illuminate\Http\Request;

class ExploreController extends Controller
{
    use CountsWithStaleWhileRevalidate;

    // The dataset filter's DISTINCT over occurrences can read millions of rows, and crawlers walk
    // every dataset page by page. Two at a time is plenty for people; the rest are told to retry
    // instead of piling up on the database (which also starved the map search and everything else).
    private const HEAVY_SLOTS = 2;

    public function index(Request $request)
    {
        $slot = null;

        try {
            if ($request->filled('dataset_key')) {
                $slot = $this->acquireHeavySlot();
                if (!$slot) {
                    return $this->busy();
                }
            }

            return $this->list($request);
        } catch (\Illuminate\Database\QueryException $e) {
            // 1969 = max_statement_time exceeded: say so, instead of a 500 that looks like a bug.
            if (($e->errorInfo[1] ?? null) === 1969) {
                return $this->busy();
            }
            throw $e;
        } finally {
            $slot?->release();
        }
    }

    private function acquireHeavySlot(): ?\Illuminate\Contracts\Cache\Lock
    {
        for ($i = 0; $i < self::HEAVY_SLOTS; $i++) {
            $lock = \Illuminate\Support\Facades\Cache::lock('explore:heavy:' . $i, 45);
            if ($lock->get()) {
                return $lock;
            }
        }
        return null;
    }

    private function busy()
    {
        return response()->view('explore-busy', [], 503)->header('Retry-After', '30');
    }

    private function list(Request $request)
    {
        // Block bot crawlers hitting absurd page numbers (causes full-table OFFSET scan)
        if ((int) $request->get('page', 1) > 5000) {
            abort(404);
        }

        // NOTE: a filter for blank-locality rows (verbatim_locality/municipality/county/
        // state_province all empty) was tried here and reverted — the OR across four
        // unindexed columns forced a slow scan over tens of millions of rows, which piled
        // up alongside the concurrent GBIF import and starved it of I/O. Revisit with a
        // proper index (or a generated/stored column) once the import isn't running.
        $query = LocalityGroup::query()->where('occurrence_count', '>', 0);

        if ($request->filled('q')) {
            $q = $request->q;
            $query->whereRaw(
                'MATCH(locality_string) AGAINST(? IN BOOLEAN MODE)',
                [$q]
            );
        }

        if ($request->filled('country')) {
            $query->where('country_code', strtoupper($request->country));
        }

        if ($request->filled('dataset_key')) {
            $query->joinSub(
                \Illuminate\Support\Facades\DB::table('occurrences')
                    ->select('locality_group_id')
                    ->where('dataset_key', $request->dataset_key)
                    ->whereNotNull('locality_group_id')
                    ->whereNull('deleted_at')
                    ->distinct(),
                'ds_occ',
                'locality_groups.id', '=', 'ds_occ.locality_group_id'
            );
        }

        if ($request->filled('status')) {
            match ($request->status) {
                'ungeoreferenced' => $query->where('ungeoreferenced_count', '>', 0),
                'has_suggestion'  => $query->where('pending_count', '>', 0),
                'validated'       => $query->where('validated_count', '>', 0),
                'georeferenced'   => $query->whereRaw('occurrence_count > ungeoreferenced_count'),
                'inconsistent'    => $query->where('consistency_status', 'inconsistent'),
                default           => null,
            };
        }

        $perPage  = 50;
        $page     = $request->integer('page', 1) ?: 1;
        $cacheKey = 'explore_count_' . md5(json_encode($request->only(['q', 'country', 'dataset_key', 'status'])));
        // Snapshot before the ->orderBy()/->forPage() below mutate $query — the stale-refresh
        // closure runs after the response, and on any page > 1 a count over a query that already
        // carries this request's offset returns 0, which then got cached for an hour.
        $countQuery = clone $query;
        $total    = $this->countWithStaleWhileRevalidate($cacheKey, fn() => (clone $countQuery)->count());

        if ($request->filled('q')) {
            $q    = $request->q;
            $rows = $query
                ->orderByRaw(
                    'MATCH(locality_string) AGAINST(? IN BOOLEAN MODE) DESC',
                    [$q]
                )
                ->forPage($page, $perPage)
                ->get();
        } else {
            $rows = $query
                ->orderByDesc('occurrence_count')
                ->forPage($page, $perPage)
                ->get();
        }

        $groups = new \Illuminate\Pagination\LengthAwarePaginator(
            $rows, $total, $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $countries = LocalityGroup::activeCountryCodes();

        $currentDataset = null;
        if ($request->filled('dataset_key')) {
            $currentDataset = \Illuminate\Support\Facades\DB::table('datasets')
                ->where('key', $request->dataset_key)
                ->first(['title', 'institution_code', 'collection_code']);
        }

        return view('explore', compact('groups', 'countries', 'currentDataset'));
    }

}
