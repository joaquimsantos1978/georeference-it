<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GeorefSuggestion;
use App\Models\Occurrence;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OccurrenceController extends Controller
{
    // Populated per-page by preloadSuggestions(), keyed by locality_group_id — lets
    // resolveGeoref() do a plain array lookup instead of a query per occurrence.
    private array $suggestionCache = [];

    // Same keys, only for groups whose "winning" suggestion is one of several competing system
    // clusters: every pending system suggestion of the group. See preloadSuggestions().
    private array $clusterCache = [];

    // Per occurrence id, the suggestions its author left it out of: it never receives those.
    private array $excludedFrom = [];

    // Per group, ranked alternatives for such records, loaded only when needed.
    private array $candidateCache = [];

    // Floor for a cluster's reach: a centroid may claim an occurrence up to its own
    // coordinate_uncertainty_m away, but never less than this.
    private const MIN_CLUSTER_RADIUS_M = 1000;

    // MariaDB error 1969: statement aborted by max_statement_time.
    private const MYSQL_QUERY_INTERRUPTED = 1969;

    // How long an exact COUNT(*) may run before index() gives up on it and answers without a total.
    private const COUNT_TIMEOUT_SECONDS = 5;

    // Same string used for both manually- and system-submitted georeferences (see
    // GeorefController::submit()) — keeps georeferenceProtocol consistent regardless
    // of who/what produced the suggestion.
    private const GEOREFERENCE_PROTOCOL = 'Georeferencing Quick Reference Guide (Zermoglio et al. 2020, https://doi.org/10.35035/e09p-h128)';

    // Upper bound for the occurrenceIDs filter; stays under index()'s perPage cap of
    // 500 so every requested record fits on page 1.
    private const MAX_OCCURRENCE_IDS = 200;

    // Records that are given a suggestion's coordinates. 'gbif_georeferenced' is deliberately
    // not here: a record with GBIF coordinates only takes a suggestion once someone marks it
    // for correction, which moves it to 'has_suggestion'.
    private const SUGGESTION_STATUSES = ['validated', 'has_suggestion', 'conflicted'];

    // Sources of suggestions computed automatically from coordinates that already existed,
    // one per cluster. Anything else without a user was typed by an anonymous visitor.
    private const AUTOMATIC_SOURCES = ['GBIF', 'GBIF_CONSISTENCY_CHECK'];

    private const VERIFICATION_STATUS = [
        'validated'          => 'verified by contributor',
        'has_suggestion'     => 'requires verification',
        'conflicted'         => 'requires verification',
        'gbif_georeferenced' => 'requires verification',
        'ungeoreferenced'    => 'requires georeference',
    ];

    // Standard DwC JSON-LD context — maps camelCase term names to their IRIs
    private const JSONLD_CONTEXT = [
        '@vocab'                          => 'http://rs.tdwg.org/dwc/terms/',
        'dcterms'                         => 'http://purl.org/dc/terms/',
        'occurrenceID'                    => 'dwc:occurrenceID',
        'datasetKey'                      => 'dcterms:datasetKey',
        'institutionCode'                 => 'dwc:institutionCode',
        'collectionCode'                  => 'dwc:collectionCode',
        'catalogNumber'                   => 'dwc:catalogNumber',
        'basisOfRecord'                   => 'dwc:basisOfRecord',
        'scientificName'                  => 'dwc:scientificName',
        'taxonRank'                       => 'dwc:taxonRank',
        'kingdom'                         => 'dwc:kingdom',
        'family'                          => 'dwc:family',
        'eventDate'                       => 'dwc:eventDate',
        'recordedBy'                      => 'dwc:recordedBy',
        'higherGeography'                 => 'dwc:higherGeography',
        'country'                         => 'dwc:country',
        'countryCode'                     => 'dwc:countryCode',
        'stateProvince'                   => 'dwc:stateProvince',
        'county'                          => 'dwc:county',
        'municipality'                    => 'dwc:municipality',
        'island'                          => 'dwc:island',
        'islandGroup'                     => 'dwc:islandGroup',
        'waterBody'                       => 'dwc:waterBody',
        'verbatimLocality'                => 'dwc:verbatimLocality',
        'decimalLatitude'                 => 'dwc:decimalLatitude',
        'decimalLongitude'                => 'dwc:decimalLongitude',
        'geodeticDatum'                   => 'dwc:geodeticDatum',
        'coordinateUncertaintyInMeters'   => 'dwc:coordinateUncertaintyInMeters',
        'georeferencedBy'                 => 'dwc:georeferencedBy',
        'georeferencedDate'               => 'dwc:georeferencedDate',
        'georeferenceProtocol'            => 'dwc:georeferenceProtocol',
        'georeferenceSources'             => 'dwc:georeferenceSources',
        'georeferenceRemarks'             => 'dwc:georeferenceRemarks',
        'georeferenceVerificationStatus'  => 'dwc:georeferenceVerificationStatus',
    ];

    public function index(Request $request): Response|JsonResponse|StreamedResponse
    {
        $query = Occurrence::query()->with(['localityGroup']);

        // Batch lookup by GBIF occurrence key ("123|456|..."), so a client that
        // already knows which records it cares about (e.g. Expeditia checking one
        // expedition's specimens) makes one request per MAX_OCCURRENCE_IDS records
        // instead of one GET occurrences/{id} each. Non-numeric entries are ignored;
        // unknown keys are simply absent from the response.
        $requestedIds = null;
        if ($request->filled('occurrenceIDs')) {
            $ids = collect(explode('|', (string) $request->occurrenceIDs))
                ->map(fn($id) => trim($id))
                ->filter(fn($id) => ctype_digit($id))
                ->unique()
                ->take(self::MAX_OCCURRENCE_IDS)
                ->values()
                ->all();
            $requestedIds = $ids;
            $query->whereIn('gbif_occurrence_key', $ids ?: ['']);
        }
        if ($request->filled('country')) {
            $query->where('country_code', strtoupper($request->country));
        }
        if ($request->filled('datasetKey')) {
            $query->where('dataset_key', $request->datasetKey);
        }
        if ($request->filled('institutionCode')) {
            $query->where('institution_code', $request->institutionCode);
        }
        if ($request->filled('status')) {
            $query->whereIn('georef_status', explode('|', $request->status));
        }
        if ($request->filled('scientificName')) {
            $query->where('scientific_name', 'like', '%' . $request->scientificName . '%');
        }
        // 'updated_at' doubles as "last georeferenced/status-changed" — there's no
        // separate per-occurrence georeference timestamp column, but this is what the
        // idx_georef_status_updated_id index (see migration 2026_06_29_185043) exists
        // for, and ImpactController's recent-activity feed already relies on the same
        // proxy. Dates are inclusive, interpreted at day granularity.
        if ($request->filled('georeferencedAfter')) {
            $query->where('updated_at', '>=', $request->georeferencedAfter);
        }
        if ($request->filled('georeferencedBefore')) {
            $query->where('updated_at', '<=', $request->georeferencedBefore . ' 23:59:59');
        }

        $filtered = !empty($query->getQuery()->wheres);

        if ($request->get('format') === 'csv') {
            return $this->csvResponse($query, $request);
        }

        $perPage = min(max((int) $request->get('perPage', 100), 1), 500);
        $page    = max((int) $request->get('page', 1), 1);

        // Not paginate(): its COUNT(*) over ~250M occurrences blows past the web
        // max_statement_time (20s) for unfiltered or broad queries, which surfaced as a
        // bare HTTP 500. The total is resolved separately (estimate / cached / unknown)
        // and the page itself is fetched with one extra row to learn whether a next page
        // exists, so paging works even when no total is available.
        try {
            [$total, $totalIsEstimate] = $this->resolveTotal($query, $filtered);
            $rows = (clone $query)->forPage($page, $perPage + 1)->get();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) == self::MYSQL_QUERY_INTERRUPTED) {
                return response()->json([
                    'error'   => 'query_timeout',
                    'message' => 'This query is too broad to answer in time. Narrow it with filters such as country, datasetKey, institutionCode or status, or use occurrenceIDs.',
                ], 503, ['Retry-After' => '60']);
            }
            throw $e;
        }

        $hasMore  = $rows->count() > $perPage;
        $pageRows = $rows->take($perPage)->values();
        $lastPage = $total === null ? null : max((int) ceil($total / $perPage), 1);
        $this->preloadSuggestions($pageRows);
        $records = $pageRows->map(fn($o) => $this->format($o))->all();

        // For an occurrenceIDs lookup: which of the requested keys we hold no record of. Such a
        // record may simply be newer than our last GBIF import — opening
        // https://georeference.it/georef?gbif=<key> imports it on the spot. Only reported when this
        // page holds the whole answer.
        $missingOccurrenceIDs = null;
        if ($requestedIds !== null && $page === 1 && !$hasMore) {
            $found = array_flip(array_map(fn($r) => (string) ($r['occurrenceID'] ?? ''), $records));
            $missingOccurrenceIDs = array_values(array_filter($requestedIds, fn($id) => !isset($found[$id])));
        }

        if ($this->wantsJsonLd($request)) {
            return $this->jsonldResponse([
                '@context'     => self::JSONLD_CONTEXT,
                '@type'        => 'owl:Ontology',
                'totalRecords' => $total,
                'currentPage'  => $page,
                'lastPage'     => $lastPage,
                '@graph'       => array_map(fn($r) => $this->toJsonLdNode($r), $records),
            ]);
        }

        return response()->json([
            'meta' => [
                'total'           => $total,
                'totalIsEstimate' => $totalIsEstimate,
                'perPage'         => $perPage,
                'currentPage'     => $page,
                'lastPage'        => $lastPage,
                'nextPageUrl'     => $hasMore ? $request->fullUrlWithQuery(['page' => $page + 1]) : null,
                'prevPageUrl'     => $page > 1 ? $request->fullUrlWithQuery(['page' => $page - 1]) : null,
            ] + ($missingOccurrenceIDs !== null ? [
                'missingOccurrenceIDs' => $missingOccurrenceIDs,
                'importUrlTemplate'    => url('/georef') . '?gbif={occurrenceID}',
            ] : []),
            'data' => $records,
        ]);
    }

    /**
     * Total matching records for the index query, without ever letting COUNT(*) fail the request.
     *
     * Returns [total|null, isEstimate]:
     *  - no filters: InnoDB's row estimate for the table (instant; includes soft-deleted rows,
     *    so flagged as an estimate), cached for an hour;
     *  - filtered: exact COUNT(*) under a short statement timeout, cached for an hour;
     *  - count too slow: null, remembered for 15 minutes so later requests don't each pay
     *    the timeout again (clients then rely on nextPageUrl).
     */
    private function resolveTotal($query, bool $filtered): array
    {
        if (!$filtered) {
            return [Cache::remember('api:occurrences:estimated-total', 3600, fn() => (int) DB::table('information_schema.tables')
                ->where('table_schema', DB::getDatabaseName())
                ->where('table_name', 'occurrences')
                ->value('table_rows')), true];
        }

        $base     = $query->toBase();
        $cacheKey = 'api:occurrences:total:' . md5($base->toSql() . json_encode($base->getBindings()));
        $cached   = Cache::get($cacheKey);
        if ($cached !== null) {
            return [$cached['n'], false];
        }

        $previous = DB::selectOne('SELECT @@session.max_statement_time AS t')->t ?? 0;
        try {
            DB::statement('SET SESSION max_statement_time = ' . self::COUNT_TIMEOUT_SECONDS);
            $total = (clone $query)->count();
            Cache::put($cacheKey, ['n' => $total], 3600);

            return [$total, false];
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) != self::MYSQL_QUERY_INTERRUPTED) {
                throw $e;
            }
            Cache::put($cacheKey, ['n' => null], 900);

            return [null, false];
        } finally {
            DB::statement('SET SESSION max_statement_time = ' . (float) $previous);
        }
    }

    private function csvResponse($query, Request $request): StreamedResponse
    {
        $columns = [
            'occurrenceID', 'datasetKey', 'institutionCode', 'collectionCode', 'catalogNumber',
            'basisOfRecord', 'scientificName', 'taxonRank', 'kingdom', 'family',
            'eventDate', 'recordedBy',
            'country', 'countryCode', 'stateProvince', 'county', 'municipality',
            'island', 'islandGroup', 'waterBody', 'verbatimLocality',
            'decimalLatitude', 'decimalLongitude', 'geodeticDatum',
            'coordinateUncertaintyInMeters', 'georeferencedBy', 'georeferencedDate',
            'georeferenceProtocol', 'georeferenceSources', 'georeferenceRemarks',
            'georeferenceVerificationStatus',
        ];

        $filename = 'georeference-it-occurrences-' . now()->format('Y-m-d') . '.csv';

        $callback = function () use ($query, $columns) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
            Csv::writeRow($out, $columns);

            $query->with(['localityGroup'])->chunk(500, function ($occurrences) use ($out, $columns) {
                $this->preloadSuggestions($occurrences);
                foreach ($occurrences as $o) {
                    $record = $this->format($o);
                    Csv::writeRow($out, array_map(fn($col) => $record[$col] ?? '', $columns));
                }
            });

            fclose($out);
        };

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'X-Accel-Buffering'   => 'no',
        ]);
    }

    public function show(Request $request, string $occurrenceID): Response|JsonResponse
    {
        $occurrence = Occurrence::with(['localityGroup'])
            ->where('gbif_occurrence_key', $occurrenceID)
            ->firstOrFail();

        // index() calls this before format()-ing its page of results; show() never did,
        // so resolveGeoref() always found an empty $suggestionCache here and silently fell
        // through to GBIF's own coordinates (or null) even when a pending, not-yet-validated
        // suggestion existed for this occurrence's group.
        $this->preloadSuggestions([$occurrence]);
        $record = $this->format($occurrence);

        if ($this->wantsJsonLd($request)) {
            return $this->jsonldResponse(array_merge(
                ['@context' => self::JSONLD_CONTEXT],
                $this->toJsonLdNode($record)
            ));
        }

        return response()->json($record);
    }

    private function wantsJsonLd(Request $request): bool
    {
        return str_contains($request->header('Accept', ''), 'application/ld+json')
            || $request->get('format') === 'jsonld';
    }

    private function jsonldResponse(array $data): Response
    {
        return response(
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            200,
            ['Content-Type' => 'application/ld+json; charset=utf-8']
        );
    }

    private function toJsonLdNode(array $record): array
    {
        $node = ['@type' => 'dwc:Occurrence'];

        if (!empty($record['occurrenceID'])) {
            $node['@id'] = 'https://www.gbif.org/occurrence/' . $record['occurrenceID'];
        }

        // Platform-specific fields don't belong in JSON-LD output
        unset(
            $record['georef_status'], $record['localityGroupID'], $record['georef_url'],
            $record['diverges_from_gbif'], $record['georeferencePoints']
        );

        return array_merge($node, array_filter($record, fn($v) => $v !== null));
    }

    private function divergesFromGbif(Occurrence $o, array $georef): bool
    {
        if ($o->gbif_decimal_latitude === null) return false;
        if ($georef['lat'] === null) return false;
        if ($georef['sources'] === 'GBIF') return false;

        $latDiff = abs((float) $georef['lat'] - (float) $o->gbif_decimal_latitude);
        $lngDiff = abs((float) $georef['lng'] - (float) $o->gbif_decimal_longitude);
        return $latDiff > 0.0001 || $lngDiff > 0.0001;
    }

    private function format(Occurrence $o): array
    {
        $georef = $this->resolveGeoref($o);

        return [
            'occurrenceID'                   => $o->gbif_occurrence_key,
            'datasetKey'                     => $o->dataset_key,
            'institutionCode'                => $o->institution_code,
            'collectionCode'                 => $o->collection_code,
            'catalogNumber'                  => $o->catalog_number,
            'basisOfRecord'                  => $o->basis_of_record,
            'scientificName'                 => $o->scientific_name,
            'taxonRank'                      => $o->taxon_rank,
            'kingdom'                        => $o->kingdom,
            'phylum'                         => $o->phylum,
            'class'                          => $o->class,
            'order'                          => $o->order,
            'family'                         => $o->family,
            'genus'                          => $o->genus,
            'specificEpithet'                => $o->specific_epithet,
            'typeStatus'                     => $o->type_status,
            'eventDate'                      => $o->event_date,
            'year'                           => $o->year,
            'month'                          => $o->month,
            'day'                            => $o->day,
            'recordedBy'                     => $o->recorded_by,
            'higherGeography'                => $o->higher_geography,
            'country'                        => $o->country,
            'countryCode'                    => $o->country_code,
            'stateProvince'                  => $o->state_province,
            'county'                         => $o->county,
            'municipality'                   => $o->municipality,
            'island'                         => $o->island,
            'islandGroup'                    => $o->island_group,
            'waterBody'                      => $o->water_body,
            'verbatimLocality'               => $o->verbatim_locality,
            'decimalLatitude'                => $georef['lat'],
            'decimalLongitude'               => $georef['lng'],
            'geodeticDatum'                  => $georef['datum'],
            'coordinateUncertaintyInMeters'  => $georef['uncertainty'],
            'georeferencedBy'                => $georef['by'],
            'georeferencedDate'              => $georef['date'],
            'georeferenceProtocol'           => $georef['protocol'],
            'georeferenceSources'            => $georef['sources'],
            'georeferenceRemarks'            => $georef['remarks'],
            'georeferenceVerificationStatus' => self::VERIFICATION_STATUS[$o->georef_status] ?? 'requires georeference',
            // Non-DwC platform metadata (omitted from JSON-LD nodes)
            'georef_status'                  => $o->georef_status,
            'localityGroupID'                => $o->locality_group_id,
            'georef_url'                     => $o->locality_group_id
                ? rtrim(config('app.url'), '/') . '/georef?group=' . $o->locality_group_id
                : null,
            'diverges_from_gbif'             => $this->divergesFromGbif($o, $georef),
            // Net weighted votes of the suggestion being served; null when the coordinates
            // don't come from a suggestion.
            'georeferencePoints'             => $georef['points'],
        ];
    }

    // Batch-resolves the "winning" suggestion (same ranking resolveGeoref() used to compute
    // per-occurrence: validated before pending, then highest net weighted vote) for every
    // locality_group_id present in $occurrences, in a single query — replaces what used to
    // be one query per occurrence (with two correlated subqueries each in its ORDER BY),
    // observed taking ~3 minutes for a 99-row page. ROW_NUMBER() OVER (PARTITION BY ...)
    // picks exactly one winner per group in the same pass; MariaDB 10.2+ (this app targets
    // 10.11) supports window functions.
    private function preloadSuggestions(iterable $occurrences): void
    {
        $this->suggestionCache = [];
        $this->clusterCache = [];
        $this->candidateCache = [];
        $this->excludedFrom = DB::table('georef_suggestion_exclusions')
            ->whereIn('occurrence_id', collect($occurrences)->pluck('id')->all())
            ->get(['occurrence_id', 'suggestion_id'])
            ->groupBy('occurrence_id')
            ->map(fn($rows) => $rows->pluck('suggestion_id')->all())
            ->all();

        $groupIds = collect($occurrences)
            ->filter(fn($o) => in_array($o->georef_status, self::SUGGESTION_STATUSES))
            ->pluck('locality_group_id')
            ->filter()
            ->unique()
            ->values();

        if ($groupIds->isEmpty()) {
            return;
        }

        $placeholders = implode(',', array_fill(0, $groupIds->count(), '?'));
        $rows = DB::select("
            SELECT * FROM (
                SELECT gs.*,
                    ROW_NUMBER() OVER (
                        PARTITION BY gs.locality_group_id
                        ORDER BY FIELD(gs.status, 'validated', 'pending'),
                            (SELECT COALESCE(SUM(CASE WHEN gv.vote='agree' THEN ul.vote_weight ELSE 0 END), 0)
                             FROM georef_validations gv
                             JOIN users u ON u.id = gv.user_id
                             LEFT JOIN user_levels ul ON ul.id = u.user_level_id
                             WHERE gv.suggestion_id = gs.id)
                            -
                            (SELECT COALESCE(SUM(CASE WHEN gv.vote='disagree' THEN ul.vote_weight ELSE 0 END), 0)
                             FROM georef_validations gv
                             JOIN users u ON u.id = gv.user_id
                             LEFT JOIN user_levels ul ON ul.id = u.user_level_id
                             WHERE gv.suggestion_id = gs.id)
                            DESC
                    ) AS rn
                FROM georef_suggestions gs
                WHERE gs.locality_group_id IN ({$placeholders})
                  AND gs.decimal_latitude IS NOT NULL
                  AND gs.status IN ('validated', 'pending')
            ) ranked
            WHERE rn = 1
        ", $groupIds->all());

        $prototype = new GeorefSuggestion();
        $suggestions = EloquentCollection::make(
            collect($rows)->map(fn($row) => $prototype->newFromBuilder((array) $row))
        );
        $suggestions->load('user:id,name,public_name,orcid');

        foreach ($suggestions as $suggestion) {
            $this->suggestionCache[$suggestion->locality_group_id] = $suggestion;
        }

        // When the winner is a pending system suggestion and the group has several of them,
        // they are competing clusters (one per cluster of the group's
        // occurrences, see GbifService::checkConsistency()) — not alternatives for the whole
        // group. While nobody has endorsed any of them the "winner" is arbitrary (ties at 0
        // votes), so keep all of them and let resolveGeoref() pick the cluster each occurrence
        // actually belongs to. Once one has a positive score it applies like any other winner:
        // proximity would pick by the record's GBIF coordinates, which may be the error being
        // corrected.
        $systemGroupIds = $suggestions
            // (user_id alone isn't enough: anonymous visitors' suggestions have none either.)
            ->filter(fn($s) => $s->status === 'pending' && $s->user_id === null && $s->total_points <= 0
                && in_array($s->georeference_sources, self::AUTOMATIC_SOURCES, true))
            ->pluck('locality_group_id')
            ->all();

        if ($systemGroupIds) {
            GeorefSuggestion::whereIn('locality_group_id', $systemGroupIds)
                ->where('status', 'pending')
                ->whereNull('user_id')
                ->whereIn('georeference_sources', self::AUTOMATIC_SOURCES)
                ->whereNotNull('decimal_latitude')
                ->get()
                ->groupBy('locality_group_id')
                ->filter(fn($clusters) => $clusters->count() > 1)
                ->each(fn($clusters, $groupId) => $this->clusterCache[$groupId] = $clusters->all());
        }
    }

    // Competing system clusters: the cluster an occurrence belongs to is the one whose centroid
    // lies within its own uncertainty radius of the occurrence's GBIF point (nearest wins).
    // null = no cluster claims it, so the occurrence keeps its own coordinates; an occurrence
    // with no coordinates of its own can't be told apart either, so it gets none (previously it
    // got an arbitrary cluster's centroid).
    private function nearestCluster(Occurrence $o, array $clusters): ?GeorefSuggestion
    {
        if ($o->gbif_decimal_latitude === null || $o->gbif_decimal_longitude === null) {
            return null;
        }

        $lat = (float) $o->gbif_decimal_latitude;
        $lng = (float) $o->gbif_decimal_longitude;
        $best = null;
        $bestDist = INF;

        foreach ($clusters as $cluster) {
            if ($cluster->total_points < 0) {
                continue;   // voted down
            }

            $dist = $this->distanceMeters($lat, $lng, (float) $cluster->decimal_latitude, (float) $cluster->decimal_longitude);
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $best = $cluster;
            }
        }

        return $best !== null && $bestDist <= max((float) $best->coordinate_uncertainty_m, self::MIN_CLUSTER_RADIUS_M)
            ? $best
            : null;
    }

    private function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $p = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $p / 2) ** 2
            + cos($lat1 * $p) * cos($lat2 * $p) * sin(($lng2 - $lng1) * $p / 2) ** 2;

        return 2 * 6371000 * asin(min(1.0, sqrt($a)));
    }

    private function georeferencedBy(GeorefSuggestion $suggestion): string
    {
        if ($suggestion->user_id) {
            if (!($suggestion->user?->public_name ?? true)) {
                return 'georeference.it contributor';
            }

            return $suggestion->user?->name
                . ($suggestion->user?->orcid ? ' (https://orcid.org/' . $suggestion->user->orcid . ')' : '');
        }

        // No user: either computed automatically from coordinates that already existed
        // (system), or submitted by a visitor without an account, who may have typed a name.
        if (in_array($suggestion->georeference_sources, self::AUTOMATIC_SOURCES, true)) {
            return 'georeference.it system';
        }

        return trim((string) $suggestion->anon_name) ?: 'georeference.it contributor';
    }

    // Best of the group's other suggestions for a record left out of the one it would get.
    // Competing clusters are skipped: which one applies was already decided above.
    private function nextBest(int $groupId, array $excluded): ?GeorefSuggestion
    {
        $this->candidateCache[$groupId] ??= GeorefSuggestion::where('locality_group_id', $groupId)
            ->whereIn('status', ['validated', 'pending'])
            ->whereNotNull('decimal_latitude')
            ->orderByRaw("FIELD(status, 'validated', 'pending')")
            ->orderByDesc('total_points')
            ->with('user:id,name,public_name,orcid')
            ->limit(50)
            ->get();

        return $this->candidateCache[$groupId]->first(fn($s) => !in_array($s->id, $excluded)
            && !(isset($this->clusterCache[$groupId]) && $s->status === 'pending' && $s->user_id === null
                && in_array($s->georeference_sources, self::AUTOMATIC_SOURCES, true)));
    }

    private function resolveGeoref(Occurrence $o): array
    {
        if (in_array($o->georef_status, self::SUGGESTION_STATUSES)) {
            $suggestion = $this->suggestionCache[$o->locality_group_id] ?? null;

            if ($suggestion && isset($this->clusterCache[$o->locality_group_id])) {
                $suggestion = $this->nearestCluster($o, $this->clusterCache[$o->locality_group_id]);
            }

            $excluded = $this->excludedFrom[$o->id] ?? [];
            if ($suggestion && in_array($suggestion->id, $excluded)) {
                $suggestion = $this->nextBest($o->locality_group_id, $excluded);
            }

            if ($suggestion) {
                return [
                    'lat'         => $suggestion->decimal_latitude,
                    'lng'         => $suggestion->decimal_longitude,
                    'datum'       => $suggestion->geodetic_datum ?? 'WGS84',
                    'uncertainty' => $suggestion->coordinate_uncertainty_m,
                    'by'          => $this->georeferencedBy($suggestion),
                    'date'        => $suggestion->georeferenced_date ?? $suggestion->created_at?->toDateString(),
                    'protocol'    => $suggestion->georeference_protocol ?? self::GEOREFERENCE_PROTOCOL,
                    'sources'     => $suggestion->georeference_sources ?? 'georeference.it',
                    'remarks'     => $suggestion->georeference_remarks,
                    'points'      => (int) $suggestion->total_points,
                ];
            }
        }

        if ($o->gbif_decimal_latitude !== null) {
            return [
                'lat'         => $o->gbif_decimal_latitude,
                'lng'         => $o->gbif_decimal_longitude,
                'datum'       => $o->gbif_geodetic_datum,
                'uncertainty' => $o->gbif_coordinate_uncertainty_m,
                'by'          => null,
                'date'        => null,
                'protocol'    => null,
                'sources'     => 'GBIF',
                'remarks'     => null,
                'points'      => null,
            ];
        }

        return [
            'lat' => null, 'lng' => null, 'datum' => null, 'uncertainty' => null,
            'by' => null, 'date' => null, 'protocol' => null, 'sources' => null, 'remarks' => null,
            'points' => null,
        ];
    }
}
