<?php
namespace App\Http\Controllers;
use App\Models\CoolingSession;
use App\Models\CoolingSetting;
use App\Services\EnergyEstimator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class CoolingController extends Controller {
    public function __construct(private EnergyEstimator $estimator) {}
    private function inputFor(CoolingSession $s): array {
        return [
            'started_at' => $s->started_at, 'ended_at' => $s->ended_at, 'eco_at' => $s->eco_at,
            'room_heat' => $s->room_heat, 'temperature' => $s->temperature,
            'temperature_changes' => $s->temperature_changes ?? [],
        ];
    }
    public function dashboard() {
        return response()->view('dashboard', ['initialState' => $this->journalState()])->header('Cache-Control', 'private, no-store');
    }
    public function state() {
        return response()->json($this->journalState())->header('Cache-Control', 'private, no-store');
    }
    private function journalState(): array {
        $sessions = CoolingSession::orderByDesc('started_at')->get();
        $completed = $sessions->whereNotNull('ended_at'); $now = CarbonImmutable::now('Asia/Manila');
        $sum = function ($from, $to, bool $includeTemperature = false) use ($completed) {
            $total = ['kwh' => 0, 'cost' => 0, 'hours' => 0];
            $byTemperature = [];
            foreach ($completed as $s) {
                if ($s->started_at->gte($to) || $s->ended_at->lte($from)) { continue; }
                $part = $this->estimator->calculate($this->inputFor($s), $s->assumptions, $from, $to);
                foreach ($total as $key => $value) { $total[$key] += $part[$key]; }
                if ($includeTemperature) {
                    foreach ($part['temperature_breakdown'] as $slice) {
                        $temperature = $slice['temperature'];
                        $byTemperature[$temperature] ??= ['temperature' => $temperature, 'hours' => 0, 'kwh' => 0, 'cost' => 0];
                        foreach (['hours', 'kwh', 'cost'] as $key) {
                            $byTemperature[$temperature][$key] += $slice[$key];
                        }
                    }
                }
            }
            if ($includeTemperature) {
                ksort($byTemperature);
                $total['temperature_breakdown'] = array_values($byTemperature);
            }
            return $total;
        };
        $week = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $now->startOfDay()->subDays($i);
            $week[] = ['date' => $day->toDateString()] + $sum($day, $day->addDay());
        }
        $active = $sessions->firstWhere('active_slot', 1);
        $month = $sum($now->startOfMonth(), $now->startOfMonth()->addMonth(), true);
        $comparison = $month['temperature_breakdown'];
        unset($month['temperature_breakdown']);
        return ['settings' => CoolingSetting::current(), 'server_now' => $now->toIso8601String(),
            'sessions' => $completed->values(),
            'active' => $active ? $active->toArray() + ['live_estimate' => $this->estimator->calculate(
                array_replace($this->inputFor($active), ['ended_at' => $now]), $active->assumptions)] : null,
            'today' => $sum($now->startOfDay(), $now->startOfDay()->addDay()),
            'month' => $month, 'temperature_comparison' => $comparison, 'week' => $week];
    }
    private function journalWrite(callable $action) {
        return DB::transaction(function () use ($action) {
            // One AC has one timeline. Serialize edits from different household members.
            CoolingSetting::query()->insertOrIgnore(['id' => 1, 'values' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            CoolingSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            return $action();
        });
    }
    private function details(Request $r): array {
        return $r->validate(['temperature' => ['required', 'integer', 'between:16,30'],
            'room_heat' => ['required', Rule::in(['comfortable', 'warm', 'hot'])],
            'fan' => ['required', Rule::in(['low', 'medium', 'high', 'auto'])],
            'notes' => ['nullable', 'string', 'max:1000']]);
    }
    private function times(Request $r): array {
        $format = 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s';
        $data = $r->validate([
            'started_at' => ['required', $format, 'before_or_equal:now'],
            'ended_at' => ['required', $format, 'after:started_at', 'before_or_equal:now'],
            'eco_at' => ['nullable', $format, 'after_or_equal:started_at', 'before_or_equal:ended_at'],
            'temperature_changes' => ['sometimes', 'array', 'list', 'max:100'],
            'temperature_changes.*' => ['required', 'array:at,temperature'],
            'temperature_changes.*.at' => ['required', $format],
            'temperature_changes.*.temperature' => ['required', 'integer', 'between:16,30'],
        ]);
        if (CarbonImmutable::parse($data['ended_at'])->timestamp - CarbonImmutable::parse($data['started_at'])->timestamp > 7 * 86400) {
            throw ValidationException::withMessages(['ended_at' => 'A manual session can be at most 7 days long.']);
        }
        if (isset($data['temperature_changes'])) {
            $data['temperature_changes'] = $this->timeline(
                $data['temperature_changes'], CarbonImmutable::parse($data['started_at']), CarbonImmutable::parse($data['ended_at'])
            );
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
    private function sessionAssumptions(?CoolingSession $session = null, array $changes = []): array
    {
        $settings = $session?->assumptions ?? CoolingSetting::current();
        unset($settings['monthly_budget']);
        if ($changes !== [] && !array_key_exists('temperature_percent_per_degree', $settings)) {
            $settings['temperature_percent_per_degree'] = CoolingSetting::current()['temperature_percent_per_degree'];
            $settings['version'] = config('cooling.version');
        }
        return $settings;
    }
    private function completedInput(Request $request, ?CoolingSession $session = null): array
    {
        $data = $this->details($request) + $this->times($request);
        if (!array_key_exists('temperature_changes', $data)) {
            $data['temperature_changes'] = $this->timeline(
                $session?->temperature_changes ?? [], CarbonImmutable::parse($data['started_at']), CarbonImmutable::parse($data['ended_at'])
            );
        }
        return $data;
    }
    private function memberName(Request $request): ?string
    {
        $member = $request->user();
        return $member?->isJournalOwner() && $member->name === 'My journal' ? 'Owner' : $member?->name;
    }
    public function estimate(Request $r) {
        $r->validate(['session_id' => ['nullable', 'integer', 'exists:cooling_sessions,id']]);
        $session = $r->filled('session_id') ? CoolingSession::findOrFail($r->input('session_id')) : null;
        $data = $this->completedInput($r, $session);
        $settings = $this->sessionAssumptions($session, $data['temperature_changes']);
        return response()->json($this->estimator->calculate($data, $settings) + [
            'temperature_percent_per_degree' => (float) ($settings['temperature_percent_per_degree'] ?? 0),
        ]);
    }
    public function store(Request $r) {
        $data = $this->completedInput($r);
        return $this->journalWrite(function () use ($data, $r) {
            $settings = $this->sessionAssumptions();
            $this->rejectOverlap($data['started_at'], $data['ended_at']);
            return response()->json(CoolingSession::create($data + [
                'logged_by_name' => $this->memberName($r),
                'assumptions' => $settings,
                'estimate' => $this->estimator->calculate($data, $settings),
            ]), 201);
        });
    }
    public function update(Request $r, CoolingSession $session) {
        return $this->journalWrite(function () use ($r, $session) {
            $session = CoolingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_if($session->active_slot, 409, 'Stop the running session before editing it.');
            $data = $this->completedInput($r, $session);
            $settings = $this->sessionAssumptions($session, $data['temperature_changes']);
            $this->rejectOverlap($data['started_at'], $data['ended_at'], $session->id);
            $session->update($data + ['assumptions' => $settings, 'estimate' => $this->estimator->calculate($data, $settings)]);
            return response()->json($session);
        });
    }
    public function start(Request $r) {
        $details = $this->details($r);
        return $this->journalWrite(function () use ($details, $r) {
            abort_if(CoolingSession::where('active_slot', 1)->exists(), 409, 'A session is already running. Refresh to see it.');
            return response()->json(CoolingSession::create($details + ['started_at' => CarbonImmutable::now('Asia/Manila'),
                'active_slot' => 1, 'started_by_name' => $this->memberName($r),
                'assumptions' => $this->sessionAssumptions()]), 201);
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
                'assumptions' => $this->sessionAssumptions($running, $changes),
            ]);
            return response()->json($running);
        });
    }
    public function eco(Request $r, CoolingSession $session) {
        return $this->journalWrite(function () use ($r, $session) {
        $session = CoolingSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
        abort_unless($session->active_slot, 409, 'This session has already stopped.');
        $data = $r->validate(['eco_at' => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'before_or_equal:now']]);
        $eco = CarbonImmutable::parse($data['eco_at'], 'Asia/Manila');
        if ($eco->lt($session->started_at->startOfMinute())) {
            throw ValidationException::withMessages(['eco_at' => 'Eco time must be within this session.']);
        }
        $session->update(['eco_at' => $eco->max($session->started_at)]);
        return response()->json($session);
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
        $input = array_replace($this->inputFor($session), $times);
        $session->update($times + ['active_slot' => null, 'stopped_by_name' => $this->memberName($r),
            'estimate' => $this->estimator->calculate($input, $session->assumptions)]);
        return response()->json($session);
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
    public function destroy(CoolingSession $session) {
        return $this->journalWrite(function () use ($session) {
            CoolingSession::whereKey($session->id)->firstOrFail()->delete();
            return response()->noContent();
        });
    }
    public function settings(Request $r) {
        return $this->journalWrite(function () use ($r) {
        $data = $r->validate(['rate' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'rate_from' => ['required', 'date_format:Y-m-d'],
            'rate_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:rate_from'],
            'normal_watts' => ['required', 'integer', 'between:50,1250'],
            'eco_watts' => ['required', 'integer', 'between:50,1250'],
            'cooldown_minutes' => ['required', 'integer', 'between:0,120'],
            'uncertainty_percent' => ['required', 'integer', 'between:10,80'],
            'temperature_percent_per_degree' => ['sometimes', 'required', 'numeric', 'between:0,10'],
            'monthly_budget' => ['sometimes', 'nullable', 'numeric', 'between:0,1000000']]);
        if (array_key_exists('monthly_budget', $data)) {
            $data['monthly_budget'] = round((float) $data['monthly_budget'], 2);
        }
        $old = CoolingSetting::current();
        if ((float) $data['rate'] !== (float) $old['rate'] || $data['rate_from'] !== $old['rate_from'] || $data['rate_until'] !== $old['rate_until']) {
            $data += ['rate_source' => 'Your manually entered Davao Light rate', 'rate_source_url' => 'https://www.davaolight.com/customer-services/faqs-rates', 'rate_status' => 'manual'];
        }
        CoolingSetting::updateOrCreate(['id' => 1], ['values' => array_replace($old, $data)]);
        return response()->json(CoolingSetting::current());
        });
    }
    public function export() {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Start (Asia/Manila)', 'End (Asia/Manila)', 'Eco start', 'Temperature C', 'Room', 'Fan', 'Hours', 'Estimated kWh', 'Estimated PHP', 'Rate PHP/kWh', 'Low kWh', 'High kWh', 'Temperature changes (PHT)', 'Started by', 'Stopped by', 'Logged by'], escape: '');
            foreach (CoolingSession::whereNotNull('ended_at')->orderBy('started_at')->cursor() as $s) {
                $e = $s->estimate;
                fputcsv($out, [$s->started_at->format('Y-m-d H:i:s'), $s->ended_at->format('Y-m-d H:i:s'),
                    $s->eco_at?->format('Y-m-d H:i:s'), $s->temperature, $s->room_heat, $s->fan,
                    $e['hours'], $e['kwh'], $e['cost'], $e['rate'], $e['low_kwh'], $e['high_kwh'],
                    implode('; ', array_map(fn ($change) => CarbonImmutable::parse($change['at'])->format('Y-m-d H:i:s').' '.(int) $change['temperature'].' C', $s->temperature_changes ?? [])),
                    $this->csvName($s->started_by_name), $this->csvName($s->stopped_by_name), $this->csvName($s->logged_by_name)], escape: '');
            }
            fclose($out);
        }, 'coolmeter-sessions-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
    private function csvName(?string $name): ?string
    {
        return $name !== null && preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $name) ? "'".$name : $name;
    }
}
