<?php
namespace App\Http\Controllers;
use App\Models\BillingRate;
use App\Models\CoolingSession;
use App\Models\CoolingSetting;
use App\Services\EnergyEstimator;
use App\Services\SessionPreview;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class CoolingController extends Controller {
    private const RECENT_SESSIONS = 4;
    private const SESSIONS_PER_PAGE = 20;
    private const ESTIMATE_FIELDS = ['id', 'started_at', 'ended_at', 'eco_at', 'temperature', 'room_heat',
        'assumptions', 'temperature_changes', 'eco_changes'];

    public function __construct(private EnergyEstimator $estimator, private SessionPreview $previews) {}
    private function inputFor(CoolingSession $s): array {
        return [
            'started_at' => $s->started_at, 'ended_at' => $s->ended_at, 'eco_at' => $s->eco_at,
            'room_heat' => $s->room_heat, 'temperature' => $s->temperature,
            'temperature_changes' => $s->temperature_changes ?? [],
            'eco_changes' => $s->eco_changes,
        ];
    }
    public function dashboard()
    {
        return response()->view('dashboard', ['initialState' => $this->journalState()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function state(Request $request)
    {
        $knownSummary = $request->query('summary');

        return response()->json($this->journalState(is_string($knownSummary) ? $knownSummary : null))
            ->header('Cache-Control', 'private, no-store');
    }

    private function journalState(?string $knownSummary = null): array
    {
        $now = CarbonImmutable::now('Asia/Manila');
        $settings = CoolingSetting::find(1) ?? new CoolingSetting();
        $historyRevision = $settings->history_revision ?? 0;
        $summary = $now->toDateString().':'.$historyRevision.':'.config('cooling.version');
        $active = CoolingSession::where('active_slot', 1)->first();
        $values = $settings->effectiveValues();
        $state = [
            'settings' => $values,
            'overview_rate' => BillingRate::forDate($values, $now->toDateString()),
            'server_now' => $now->toIso8601String(),
            'summary_key' => $summary,
            'history_revision' => $historyRevision,
            'active' => $active ? $active->toArray() + ['live_estimate' => $this->estimator->calculate(
                array_replace($this->inputFor($active), ['ended_at' => $now]), $active->assumptions)] : null,
        ];

        // Saved totals only change after a completed session changes or a new day starts.
        if ($knownSummary === $summary) {
            return $state;
        }

        $completed = CoolingSession::whereNotNull('ended_at');

        return $state + $this->journalTotals($now) + [
            'sessions_count' => (clone $completed)->count(),
            'sessions' => $completed->orderByDesc('started_at')->orderByDesc('id')
                ->limit(self::RECENT_SESSIONS)->get(),
        ];
    }

    private function sessionsOverlapping(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return CoolingSession::where('started_at', '<', $to)->where('ended_at', '>', $from);
    }

    private function calculatePeriod(CoolingSession $session, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->estimator->calculate($this->inputFor($session), $session->assumptions, $from, $to);
    }

    private function journalTotals(CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $weekStart = $today->subDays(6);
        $monthStart = $today->startOfMonth();
        $monthEnd = $monthStart->addMonth();
        $completed = $this->sessionsOverlapping($weekStart->min($monthStart), $monthEnd)
            ->orderByDesc('started_at')
            ->get([...self::ESTIMATE_FIELDS, 'estimate']);

        $sum = function (CarbonImmutable $from, CarbonImmutable $to, bool $includeTemperature = false) use ($completed) {
            $total = ['kwh' => 0, 'cost' => 0, 'hours' => 0];
            $byTemperature = [];
            foreach ($completed as $session) {
                if ($session->started_at->gte($to) || $session->ended_at->lte($from)) {
                    continue;
                }
                $contained = $session->started_at->gte($from) && $session->ended_at->lte($to);
                $part = ($contained ? $session->estimate : null) ?? $this->calculatePeriod($session, $from, $to);
                foreach (array_keys($total) as $key) {
                    $total[$key] += $part[$key];
                }
                if ($includeTemperature) {
                    $breakdown = $part['temperature_breakdown'] ?? $this->calculatePeriod($session, $from, $to)['temperature_breakdown'];
                    foreach ($breakdown as $slice) {
                        $temperature = $slice['temperature'];
                        $byTemperature[$temperature] ??= ['temperature' => $temperature, 'hours' => 0, 'kwh' => 0, 'cost' => 0];
                        foreach (['hours', 'kwh', 'cost'] as $key) {
                            $byTemperature[$temperature][$key] += $slice[$key];
                        }
                    }
                }
            }
            ksort($byTemperature);
            $total['kwh'] = round($total['kwh'], 6);
            $total['cost'] = round($total['cost'], 4);

            return [$total, array_values($byTemperature)];
        };

        $week = [];
        for ($day = $weekStart; $day->lte($today); $day = $day->addDay()) {
            [$dayTotal] = $sum($day, $day->addDay());
            $week[] = ['date' => $day->toDateString()] + $dayTotal;
        }
        [$month, $comparison] = $sum($monthStart, $monthEnd, true);

        return ['today' => $dayTotal, 'month' => $month, 'temperature_comparison' => $comparison, 'week' => $week];
    }

    public function history(Request $request)
    {
        $filters = $request->validate([
            'month' => ['bail', 'nullable', 'string', 'size:7', 'date_format:Y-m', 'not_regex:/^0000-/'],
            'page' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);
        $query = CoolingSession::whereNotNull('ended_at');
        $wholeSessions = clone $query;
        $monthEstimates = [];
        if (isset($filters['month'])) {
            $start = CarbonImmutable::parse($filters['month'].'-01', 'Asia/Manila');
            $end = $start->addMonth();
            $query = $this->sessionsOverlapping($start, $end);
            $wholeSessions = (clone $query)->where('started_at', '>=', $start)->where('ended_at', '<=', $end);
            $splitSessions = (clone $query)->where(function (Builder $query) use ($start, $end) {
                $query->where('started_at', '<', $start)->orWhere('ended_at', '>', $end);
            })->get(self::ESTIMATE_FIELDS);
            foreach ($splitSessions as $session) {
                $estimate = $this->calculatePeriod($session, $start, $end);
                $monthEstimates[$session->id] = [
                    'hours' => $estimate['hours'], 'kwh' => $estimate['kwh'], 'cost' => $estimate['cost'],
                    'eco_minutes' => $estimate['eco_minutes'],
                    'temperatures' => array_column($estimate['temperature_breakdown'], 'temperature'),
                ];
            }
        }

        // Sum saved estimates in SQL. Only sessions crossing the month boundary need clipping.
        $grammar = $wholeSessions->getQuery()->getGrammar();
        $energy = $grammar->wrap('estimate->kwh');
        $cost = $grammar->wrap('estimate->cost');
        $totals = $wholeSessions->toBase()
            ->selectRaw("COUNT(*) AS total, SUM(CAST($energy AS DOUBLE PRECISION)) AS kwh, SUM(CAST($cost AS DOUBLE PRECISION)) AS cost")
            ->first();
        $count = (int) $totals->total + count($monthEstimates);
        $pages = max(1, (int) ceil($count / self::SESSIONS_PER_PAGE));
        $page = min((int) ($filters['page'] ?? 1), $pages);
        $sessions = $query->orderByDesc('started_at')->orderByDesc('id')
            ->forPage($page, self::SESSIONS_PER_PAGE)->get()
            ->map(function (CoolingSession $session) use ($monthEstimates) {
                $record = $session->toArray();
                if (isset($monthEstimates[$session->id])) {
                    $record['month_estimate'] = $monthEstimates[$session->id];
                }

                return $record;
            });

        return response()->json([
            'sessions' => $sessions,
            'page' => $page,
            'pages' => $pages,
            'total' => $count,
            'kwh' => round((float) $totals->kwh + array_sum(array_column($monthEstimates, 'kwh')), 6),
            'cost' => round((float) $totals->cost + array_sum(array_column($monthEstimates, 'cost')), 4),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function deletedHistory(Request $request)
    {
        $filters = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:2147483647']]);
        $query = CoolingSession::onlyTrashed()->whereNotNull('ended_at');
        $pages = max(1, (int) ceil($query->count() / self::SESSIONS_PER_PAGE));
        $page = min((int) ($filters['page'] ?? 1), $pages);
        $sessions = $query->orderByDesc('deleted_at')->orderByDesc('id')
            ->forPage($page, self::SESSIONS_PER_PAGE)->get()
            ->map(fn (CoolingSession $session) => [
                'id' => $session->id,
                'started_at' => $session->started_at,
                'ended_at' => $session->ended_at,
                'deleted_at' => $session->deleted_at,
                'cost' => $session->estimate['cost'] ?? null,
                'revision' => $session->revision,
            ]);

        return response()->json([
            'sessions' => $sessions,
            'page' => $page,
            'pages' => $pages,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function session(string $id)
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);
        $session = CoolingSession::whereNotNull('ended_at')->findOrFail($key);

        return response()->json($session)->header('Cache-Control', 'private, no-store');
    }

    private function journalWrite(callable $action) {
        return DB::transaction(function () use ($action) {
            // One AC has one timeline. Serialize edits from different household members.
            CoolingSetting::query()->insertOrIgnore(['id' => 1, 'values' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            CoolingSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            return $action();
        });
    }

    private function markHistoryChanged(): void
    {
        CoolingSetting::whereKey(1)->increment('history_revision');
    }

    private function details(Request $r): array {
        return $r->validate(['temperature' => ['required', 'integer', 'between:16,30'],
            'room_heat' => ['required', Rule::in(['comfortable', 'warm', 'hot'])],
            'fan' => ['required', Rule::in(['low', 'medium', 'high', 'auto'])],
            'notes' => ['nullable', 'string', 'max:1000']]);
    }
    private function times(Request $r, ?CoolingSession $session = null): array {
        $format = 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s';
        $data = $r->validate([
            'started_at' => ['required', $format, 'before_or_equal:now'],
            'ended_at' => ['required', $format, 'after:started_at', 'before_or_equal:now'],
            'eco_at' => ['nullable', $format, 'after_or_equal:started_at', 'before_or_equal:ended_at'],
            'temperature_changes' => ['sometimes', 'array', 'list', 'max:100'],
            'temperature_changes.*' => ['required', 'array:at,temperature'],
            'temperature_changes.*.at' => ['required', $format],
            'temperature_changes.*.temperature' => ['required', 'integer', 'between:16,30'],
            'eco_changes' => ['sometimes', 'array', 'list', 'max:100'],
            'eco_changes.*' => ['required', 'array:at,enabled'],
            'eco_changes.*.at' => ['required', $format],
            'eco_changes.*.enabled' => ['required', 'boolean'],
        ]);
        $start = CarbonImmutable::parse($data['started_at'], 'Asia/Manila');
        $end = CarbonImmutable::parse($data['ended_at'], 'Asia/Manila');
        $manualLimit = 7 * 86400;
        $savedDuration = $session?->ended_at
            ? $session->ended_at->timestamp - $session->started_at->timestamp
            : 0;
        if ($end->timestamp - $start->timestamp > max($manualLimit, $savedDuration)) {
            throw ValidationException::withMessages([
                'ended_at' => $savedDuration > $manualLimit
                    ? 'Keep or shorten the duration of this saved session.'
                    : 'A manual session can be at most 7 days long.',
            ]);
        }
        if (isset($data['temperature_changes'])) {
            $data['temperature_changes'] = $this->timeline($data['temperature_changes'], $start, $end);
        }
        return $data;
    }
    private function timeline(array $changes, CarbonImmutable $start, CarbonImmutable $end, bool $allowAtEnd = false): array
    {
        $timeline = [];
        foreach ($changes as $change) {
            $at = CarbonImmutable::parse($change['at'], 'Asia/Manila')->setTimezone('Asia/Manila');
            if ($at->lte($start) || $at->gt($end) || (!$allowAtEnd && $at->eq($end))) {
                throw ValidationException::withMessages(['temperature_changes' => 'Temperature changes must be within the session, after its start.']);
            }
            if (isset($timeline[$at->timestamp])) {
                throw ValidationException::withMessages(['temperature_changes' => 'Use a different time for each temperature change.']);
            }
            $timeline[$at->timestamp] = ['at' => $at->toIso8601String(), 'temperature' => (int) $change['temperature']];
        }
        ksort($timeline);
        return array_values($timeline);
    }
    private function sessionAssumptions(?CoolingSession $session, CarbonImmutable $start): array
    {
        $settings = $session?->assumptions;
        if ($settings === null) {
            $settings = CoolingSetting::current();
            $settings = array_replace($settings, BillingRate::forDate($settings, $start->toDateString()));
        }
        unset($settings['monthly_budget']);
        return $settings;
    }
    private function completedInput(Request $request, ?CoolingSession $session = null): array
    {
        $data = $this->details($request) + $this->times($request, $session);
        if (!array_key_exists('temperature_changes', $data)) {
            $data['temperature_changes'] = $this->timeline(
                $session?->temperature_changes ?? [], CarbonImmutable::parse($data['started_at']), CarbonImmutable::parse($data['ended_at'])
            );
        }
        if (!array_key_exists('eco_changes', $data)) {
            $data['eco_changes'] = $session?->eco_changes;
        }
        if ($data['eco_changes'] !== null) {
            $data['eco_changes'] = $this->ecoTimeline(
                $data['eco_changes'], CarbonImmutable::parse($data['started_at']),
                CarbonImmutable::parse($data['ended_at'])
            );
            $data['eco_at'] = $this->firstEcoTime($data['eco_changes']);
        }
        return $data;
    }
    private function ecoTimeline(array $changes, CarbonImmutable $start, CarbonImmutable $end, bool $allowEnd = false): array
    {
        $timeline = [];
        foreach ($changes as $change) {
            $at = CarbonImmutable::parse($change['at'], 'Asia/Manila')->setTimezone('Asia/Manila');
            if ($at->lt($start) || $at->gt($end) || (!$allowEnd && $at->eq($end))) {
                throw ValidationException::withMessages(['eco_changes' => 'Eco changes must fall within this session.']);
            }
            if (isset($timeline[$at->timestamp])) {
                throw ValidationException::withMessages(['eco_changes' => 'Use a different time for each Eco change.']);
            }
            $timeline[$at->timestamp] = ['at' => $at->toIso8601String(), 'enabled' => (bool) $change['enabled']];
        }
        ksort($timeline);
        return array_values($timeline);
    }

    private function firstEcoTime(array $changes): ?string
    {
        foreach ($changes as $change) {
            if ($change['enabled']) {
                return $change['at'];
            }
        }
        return null;
    }
    private function memberName(Request $request): ?string
    {
        $member = $request->user();
        return $member?->isJournalOwner() && $member->name === 'My journal' ? 'Owner' : $member?->name;
    }
    public function estimate(Request $r) {
        $r->validate(['session_id' => ['nullable', 'integer', Rule::exists('cooling_sessions', 'id')->whereNull('deleted_at')]]);
        $session = $r->filled('session_id') ? CoolingSession::findOrFail($r->input('session_id')) : null;
        if ($session) {
            abort_if($session->active_slot, 409, 'Stop the running session before editing it.');
            $this->previews->requireRevision($r, $session);
        }
        $data = $this->completedInput($r, $session);
        $settings = $this->sessionAssumptions($session, CarbonImmutable::parse($data['started_at'], 'Asia/Manila'));
        return response()->json($this->estimator->calculate($data, $settings) + [
            'temperature_percent_per_degree' => (float) ($settings['temperature_percent_per_degree'] ?? 0),
            'assumptions' => $settings,
            'preview_token' => $this->previews->issue($r, $data, $settings, $session),
            'revision' => $session?->revision,
        ]);
    }
    public function store(Request $r) {
        $data = $this->completedInput($r);
        return $this->journalWrite(function () use ($data, $r) {
            $settings = $this->previews->assumptions($r, $data);
            $this->rejectOverlap($data['started_at'], $data['ended_at']);
            $session = CoolingSession::create($data + [
                'logged_by_name' => $this->memberName($r),
                'assumptions' => $settings,
                'estimate' => $this->estimator->calculate($data, $settings),
            ]);
            $this->markHistoryChanged();

            return response()->json($session, 201);
        });
    }
    public function update(Request $r, CoolingSession $session) {
        return $this->journalWrite(function () use ($r, $session) {
            $session = CoolingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_if($session->active_slot, 409, 'Stop the running session before editing it.');
            $this->previews->requireRevision($r, $session);
            $data = $this->completedInput($r, $session);
            $settings = $this->previews->assumptions($r, $data, $session);
            $this->rejectOverlap($data['started_at'], $data['ended_at'], $session->id);
            $session->update($data + ['assumptions' => $settings, 'estimate' => $this->estimator->calculate($data, $settings)]);
            $this->markHistoryChanged();

            return response()->json($session->fresh());
        });
    }
    public function start(Request $r) {
        $details = $this->details($r);
        return $this->journalWrite(function () use ($details, $r) {
            abort_if(CoolingSession::where('active_slot', 1)->exists(), 409, 'A session is already running. Refresh to see it.');
            $start = CarbonImmutable::now('Asia/Manila')->startOfSecond();

            return response()->json(CoolingSession::create($details + ['started_at' => $start,
                'active_slot' => 1, 'started_by_name' => $this->memberName($r),
                'assumptions' => $this->sessionAssumptions(null, $start)]), 201);
        });
    }
    public function temperature(Request $request, CoolingSession $session)
    {
        $data = $request->validate([
            'temperature' => ['required', 'integer', 'between:16,30'],
            'at' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'before_or_equal:now'],
        ]);
        return $this->journalWrite(function () use ($session, $data) {
            $running = CoolingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($running->active_slot, 409, 'This session has already stopped.');
            $changes = $running->temperature_changes ?? [];
            $current = $changes === [] ? (int) $running->temperature : end($changes)['temperature'];
            if (!isset($data['at']) && (int) $data['temperature'] === $current) {
                return response()->json($running);
            }
            if (count($changes) >= 100) {
                throw ValidationException::withMessages(['temperature' => 'This session already has 100 temperature changes.']);
            }
            $now = CarbonImmutable::now('Asia/Manila')->startOfSecond();
            $at = isset($data['at']) ? CarbonImmutable::parse($data['at'], 'Asia/Manila') : $now;
            $changes[] = ['at' => $at, 'temperature' => $data['temperature']];
            $changes = $this->timeline($changes, $running->started_at, $now, true);
            $running->update([
                'temperature_changes' => $changes,
                'assumptions' => $this->sessionAssumptions($running, $running->started_at),
            ]);
            return response()->json($running);
        });
    }
    public function eco(Request $r, CoolingSession $session) {
        return $this->journalWrite(function () use ($r, $session) {
            $session = CoolingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($session->active_slot, 409, 'This session has already stopped.');
            $this->previews->requireRevision($r, $session);
            if ($r->exists('eco_changes')) {
                $data = $r->validate([
                    'eco_changes' => ['present', 'array', 'list', 'max:100'],
                    'eco_changes.*' => ['required', 'array:at,enabled'],
                    'eco_changes.*.at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'before_or_equal:now'],
                    'eco_changes.*.enabled' => ['required', 'boolean'],
                ]);
                $changes = $this->ecoTimeline($data['eco_changes'], $session->started_at, CarbonImmutable::now('Asia/Manila'), true);
            } else {
                // Keep the earlier single-switch client usable, while preventing it
                // from discarding a multi-switch timeline it cannot display.
                $changes = $session->eco_changes;
                abort_if(is_array($changes) && count($changes) > 1, 409, 'Refresh CoolMeter to edit this Eco timeline.');
                $data = $r->validate(['eco_at' => ['present', 'nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'before_or_equal:now']]);
                $changes = [];
                if (!empty($data['eco_at'])) {
                    $at = CarbonImmutable::parse($data['eco_at'], 'Asia/Manila');
                    if ($at->lt($session->started_at->startOfMinute())) {
                        throw ValidationException::withMessages(['eco_at' => 'Eco time must be within this session.']);
                    }
                    $changes[] = ['at' => $at->max($session->started_at), 'enabled' => true];
                }
                $changes = $this->ecoTimeline($changes, $session->started_at, CarbonImmutable::now('Asia/Manila'), true);
            }
            $session->update(['eco_changes' => $changes, 'eco_at' => $this->firstEcoTime($changes)]);
            return response()->json($session->fresh());
        });
    }
    public function stop(Request $r, CoolingSession $session) {
        return $this->journalWrite(function () use ($r, $session) {
        $session = CoolingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
        abort_unless($session->active_slot, 409, 'This session has already stopped.');
        $r->validate(['ended_at' => ['nullable', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'before_or_equal:now']]);
        $end = $r->filled('ended_at') ? CarbonImmutable::parse($r->input('ended_at'), 'Asia/Manila') : CarbonImmutable::now('Asia/Manila')->startOfSecond();
        if ($end->lte($session->started_at)) {
            throw ValidationException::withMessages(['ended_at' => 'End time must follow the start time.']);
        }
        $this->rejectOverlap($session->started_at, $end, $session->id);
        $times = [
            'ended_at' => $end,
            'eco_at' => $session->eco_at?->gt($end) ? null : $session->eco_at,
            'temperature_changes' => array_values(array_filter($session->temperature_changes ?? [],
                fn ($change) => CarbonImmutable::parse($change['at'])->lt($end))),
        ];
        if ($session->eco_changes !== null) {
            $times['eco_changes'] = array_values(array_filter($session->eco_changes,
                fn ($change) => CarbonImmutable::parse($change['at'])->lt($end)));
            $times['eco_at'] = $this->firstEcoTime($times['eco_changes']);
        }
        $input = array_replace($this->inputFor($session), $times);
        $session->update($times + ['active_slot' => null, 'stopped_by_name' => $this->memberName($r),
            'estimate' => $this->estimator->calculate($input, $session->assumptions)]);
        $this->markHistoryChanged();

        return response()->json($session->fresh());
        });
    }
    private function rejectOverlap($start, $end, ?int $except = null): void {
        $q = CoolingSession::where('started_at', '<', CarbonImmutable::parse($end, 'Asia/Manila'))
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', CarbonImmutable::parse($start, 'Asia/Manila')));
        if ($except) { $q->where('id', '!=', $except); }
        if ($q->exists()) {
            throw ValidationException::withMessages(['started_at' => 'These times overlap another session for your AC.']);
        }
    }
    public function destroy(Request $request, CoolingSession $session) {
        return $this->journalWrite(function () use ($request, $session) {
            $current = CoolingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $this->previews->requireRevision($request, $current);
            if ($current->ended_at === null) {
                $current->forceDelete();
            } else {
                $current->increment('lifecycle_version');
                $current->delete();
                $this->markHistoryChanged();
            }

            return response()->noContent();
        });
    }
    public function restore(Request $request, string $id)
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);

        return $this->journalWrite(function () use ($request, $key) {
            $session = CoolingSession::withTrashed()->whereNotNull('ended_at')->lockForUpdate()->findOrFail($key);
            abort_unless($session->trashed(), 409, 'This session is already in your history.');
            $this->previews->requireRevision($request, $session);
            $this->rejectOverlap($session->started_at, $session->ended_at, $session->id);
            $session->lifecycle_version++;
            $session->restore();
            $this->markHistoryChanged();

            return response()->noContent();
        });
    }

    private function rateRules(): array
    {
        return [
            'rate' => [
                'bail',
                'sometimes',
                'required',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && strlen($value) > 16) {
                        $fail('The electricity rate must be 16 characters or fewer.');
                    }
                },
                'numeric',
                'decimal:0,4',
                'min:0.01',
                'max:100',
            ],
            'rate_from' => ['bail', 'sometimes', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'rate_until' => ['bail', 'sometimes', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
        ];
    }

    public function rateHistory()
    {
        $latestPerPeriod = BillingRate::selectRaw('MAX(id)')->groupBy('rate_from', 'rate_until');
        $rates = BillingRate::whereIn('id', $latestPerPeriod)->orderByDesc('rate_from')->orderByDesc('id')
            ->get(BillingRate::FIELDS);

        return response()->json($rates)->header('Cache-Control', 'private, no-store');
    }

    public function rate(Request $request)
    {
        return $this->saveSettings($request, $this->rateRules());
    }

    public function settings(Request $request)
    {
        return $this->saveSettings($request, $this->rateRules() + [
            'normal_watts' => ['sometimes', 'required', 'integer', 'between:50,1250'],
            'eco_watts' => ['sometimes', 'required', 'integer', 'between:50,1250'],
            'cooldown_minutes' => ['sometimes', 'required', 'integer', 'between:0,120'],
            'uncertainty_percent' => ['sometimes', 'required', 'integer', 'between:10,80'],
            'temperature_percent_per_degree' => ['sometimes', 'required', 'numeric', 'between:0,10'],
            'monthly_budget' => ['sometimes', 'nullable', 'numeric', 'between:0,1000000'],
        ]);
    }

    private function saveSettings(Request $request, array $rules)
    {
        $submitted = $request->validate($rules);
        if ($submitted === []) {
            throw ValidationException::withMessages(['settings' => 'Change at least one setting before saving.']);
        }

        $original = $request->input('original');
        abort_unless(is_array($original) && array_diff_key($submitted, $original) === [], 409,
            'Reload CoolMeter before saving these settings.');
        $original = validator(array_intersect_key($original, $submitted), $rules)->validate();

        return $this->journalWrite(function () use ($submitted, $original) {
            $current = CoolingSetting::current();
            $changes = [];
            $conflicts = [];
            foreach ($submitted as $field => $value) {
                $desired = $this->settingValue($field, $value);
                $seen = $this->settingValue($field, $original[$field]);
                $saved = $this->settingValue($field, $current[$field]);
                if ($desired === $seen || $desired === $saved) {
                    continue;
                }
                if ($seen !== $saved) {
                    $conflicts[$field] = $saved;
                } else {
                    $changes[$field] = $desired;
                }
            }

            if ($conflicts !== []) {
                return response()->json([
                    'message' => 'Someone else changed these settings. Review the saved values before saving again.',
                    'conflicts' => $conflicts,
                ], 409);
            }
            if ($changes === []) {
                return response()->json($current);
            }

            $next = array_replace($current, $changes);
            if (array_intersect_key($changes, $this->rateRules()) !== []) {
                validator($next, [
                    'rate_until' => ['date_format:Y-m-d', 'after_or_equal:rate_from'],
                ])->validate();
                $next = array_replace($next, [
                    'rate_source' => 'Your manually entered Davao Light rate',
                    'rate_source_url' => 'https://www.davaolight.com/customer-services/faqs-rates',
                    'rate_status' => 'manual',
                ]);
                BillingRate::recordReplacement($current, $next);
            }

            CoolingSetting::updateOrCreate(['id' => 1], ['values' => $next]);

            return response()->json($next);
        });
    }

    private function settingValue(string $field, mixed $value): int|float|string
    {
        return match ($field) {
            'rate_from', 'rate_until' => (string) $value,
            'monthly_budget' => round((float) $value, 2),
            'rate', 'temperature_percent_per_degree' => (float) $value,
            default => (int) $value,
        };
    }

    public function export() {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Start (Asia/Manila)', 'End (Asia/Manila)', 'Eco start', 'Temperature C', 'Room', 'Fan', 'Hours', 'Estimated kWh', 'Estimated PHP', 'Rate PHP/kWh', 'Low kWh', 'High kWh', 'Temperature changes (PHT)', 'Started by', 'Stopped by', 'Logged by', 'Eco changes (PHT)', 'Notes'], escape: '');
            foreach (CoolingSession::whereNotNull('ended_at')->orderBy('started_at')->cursor() as $s) {
                $e = $s->estimate;
                fputcsv($out, [$s->started_at->format('Y-m-d H:i:s'), $s->ended_at->format('Y-m-d H:i:s'),
                    $s->eco_at?->format('Y-m-d H:i:s'), $s->temperature, $s->room_heat, $s->fan,
                    $e['hours'], $e['kwh'], $e['cost'], $e['rate'], $e['low_kwh'], $e['high_kwh'],
                    implode('; ', array_map(fn ($change) => CarbonImmutable::parse($change['at'])->format('Y-m-d H:i:s').' '.(int) $change['temperature'].' C', $s->temperature_changes ?? [])),
                    $this->csvText($s->started_by_name), $this->csvText($s->stopped_by_name), $this->csvText($s->logged_by_name),
                    $s->eco_changes === null ? '' : implode('; ', array_map(
                        fn ($change) => CarbonImmutable::parse($change['at'])->format('Y-m-d H:i:s').' '.($change['enabled'] ? 'on' : 'off'),
                        $s->eco_changes)), $this->csvText($s->notes)], escape: '');
            }
            fclose($out);
        }, 'coolmeter-sessions-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
    private function csvText(?string $value): ?string
    {
        return $value !== null && preg_match('/\A(?:\s*[=+@-]|[\t\r\n])/u', $value) ? "'".$value : $value;
    }
}
