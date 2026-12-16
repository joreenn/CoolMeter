<?php

namespace Tests\Feature;

use App\Models\CoolingSession;
use App\Models\CoolingSetting;
use App\Services\EnergyEstimator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class JournalHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = ['temperature' => 26, 'room_heat' => 'comfortable', 'fan' => 'low'];

    private function record(CarbonImmutable $start): CoolingSession
    {
        $input = self::SETTINGS + ['started_at' => $start, 'ended_at' => $start->addHour()];
        $assumptions = CoolingSetting::current();

        return CoolingSession::create($input + [
            'assumptions' => $assumptions,
            'estimate' => app(EnergyEstimator::class)->calculate($input, $assumptions),
        ]);
    }

    private function poll(string $summary): TestResponse
    {
        return $this->getJson('/api/state?'.http_build_query(['summary' => $summary]));
    }

    public function test_overview_is_bounded_and_history_keeps_full_totals_across_pages(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 18:00:00', 'Asia/Manila'));
        $start = CarbonImmutable::parse('2026-12-01 09:00:00', 'Asia/Manila');
        $older = $this->record($start->subDays(2));
        $december = [];
        for ($i = 0; $i < 22; $i++) {
            $december[] = $this->record($start->addHours(2 * $i));
        }
        $timer = $this->postJson('/api/sessions/start', self::SETTINGS)->assertCreated()->json('id');

        $dashboard = $this->get('/')->assertOk()->getContent();
        preg_match('/<script type="application\/json" id="initial-state">(.*?)<\/script>/s', $dashboard, $match);
        $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(4, $state['sessions']);
        $this->assertSame(23, $state['sessions_count']);
        $this->assertSame($timer, $state['active']['id']);
        $this->assertSame($december[21]->id, $state['sessions'][0]['id']);

        $first = $this->getJson('/api/sessions?month=2026-12')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('page', 1)->assertJsonPath('pages', 2)->assertJsonPath('total', 22)
            ->assertJsonCount(20, 'sessions');
        $second = $this->getJson('/api/sessions?month=2026-12&page=2')->assertOk()
            ->assertJsonPath('page', 2)->assertJsonCount(2, 'sessions');
        $expected = array_reverse(array_map(fn (CoolingSession $session) => $session->id, $december));
        $this->assertSame($expected, array_merge(array_column($first->json('sessions'), 'id'), array_column($second->json('sessions'), 'id')));
        $this->assertEqualsWithDelta(22 * $december[0]->estimate['kwh'], $second->json('kwh'), 0.000001);
        $this->assertEqualsWithDelta(22 * $december[0]->estimate['cost'], $second->json('cost'), 0.000001);

        $this->getJson('/api/sessions?page=99')->assertOk()->assertJsonPath('page', 2)
            ->assertJsonPath('total', 23)->assertJsonPath('sessions.2.id', $older->id);
        $this->getJson('/api/sessions/'.$older->id)->assertOk()->assertJsonPath('id', $older->id)
            ->assertJsonPath('revision', $older->revision);
        $this->getJson('/api/sessions/'.$timer)->assertNotFound();
    }

    public function test_month_history_splits_a_session_using_its_recorded_settings_and_matches_overview(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        $this->putCoolingSettings([
            'rate' => 10, 'rate_from' => '2026-11-01', 'rate_until' => '2026-12-31',
            'eco_watts' => 500, 'temperature_percent_per_degree' => 5,
        ])->assertOk();
        $crossing = $this->createWithPreview(array_replace(self::SETTINGS, [
            'room_heat' => 'warm',
            'started_at' => '2026-11-30T23:00',
            'ended_at' => '2026-12-01T01:00',
            'temperature_changes' => [['at' => '2026-11-30T23:45', 'temperature' => 27]],
            'eco_changes' => [
                ['at' => '2026-11-30T23:30', 'enabled' => true],
                ['at' => '2026-12-01T00:30', 'enabled' => false],
            ],
        ]))->assertCreated()->json('id');
        $wholeDecember = $this->record(CarbonImmutable::parse('2026-12-01 20:00:00', 'Asia/Manila'));

        $november = $this->getJson('/api/sessions?month=2026-11')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('sessions.0.id', $crossing)
            ->assertJsonPath('sessions.0.month_estimate.hours', 1)
            ->assertJsonPath('sessions.0.month_estimate.eco_minutes', 30);
        $december = $this->getJson('/api/sessions?month=2026-12')->assertOk()
            ->assertJsonPath('total', 2)->assertJsonPath('sessions.0.id', $wholeDecember->id)
            ->assertJsonMissingPath('sessions.0.month_estimate')
            ->assertJsonPath('sessions.1.id', $crossing)
            ->assertJsonPath('sessions.1.estimate.hours', 2)
            ->assertJsonPath('sessions.1.month_estimate.hours', 1)
            ->assertJsonPath('sessions.1.month_estimate.eco_minutes', 30)
            ->assertJsonPath('sessions.1.month_estimate.temperatures', [27]);

        $this->assertEqualsWithDelta(0.69875, $november->json('kwh'), 0.000001);
        $this->assertEqualsWithDelta(6.9875, $november->json('cost'), 0.000001);
        $this->assertEqualsWithDelta(0.55575, $december->json('sessions.1.month_estimate.kwh'), 0.000001);
        $this->assertEqualsWithDelta(5.5575, $december->json('sessions.1.month_estimate.cost'), 0.000001);
        $this->assertEqualsWithDelta($wholeDecember->estimate['cost'] + 5.5575, $december->json('cost'), 0.000001);

        $overview = $this->getJson('/api/state')->assertOk()->json('month');
        $this->assertSame($overview['kwh'], $december->json('kwh'));
        $this->assertSame($overview['cost'], $december->json('cost'));

        $this->getJson('/api/sessions/'.$crossing)->assertOk()->assertJsonPath('estimate.hours', 2)
            ->assertJsonMissingPath('month_estimate');
        $all = $this->getJson('/api/sessions')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonMissingPath('sessions.1.month_estimate');
        $this->assertEqualsWithDelta($november->json('cost') + $december->json('cost'), $all->json('cost'), 0.000001);
    }

    public function test_sessions_touching_midnight_are_listed_only_in_the_month_they_used(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 12:00:00', 'Asia/Manila'));
        $midnight = CarbonImmutable::parse('2026-12-01 00:00:00', 'Asia/Manila');
        $before = $this->record($midnight->subHour());
        $after = $this->record($midnight);

        $this->getJson('/api/sessions?month=2026-11')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('sessions.0.id', $before->id)
            ->assertJsonMissingPath('sessions.0.month_estimate');
        $this->getJson('/api/sessions?month=2026-12')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('sessions.0.id', $after->id)
            ->assertJsonMissingPath('sessions.0.month_estimate');
    }

    public function test_unchanged_refresh_reads_the_running_timer_and_settings_without_scanning_completed_sessions(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 18:00:00', 'Asia/Manila'));
        $this->record(CarbonImmutable::now()->subDay());
        $summary = $this->getJson('/api/state')->assertOk()->json('summary_key');
        $timer = $this->postJson('/api/sessions/start', self::SETTINGS)->assertCreated()->json('id');
        $this->travel(2)->minutes();
        $this->putCoolingSettings(['monthly_budget' => 750])->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->poll($summary)->assertOk()->assertJsonPath('summary_key', $summary)
                ->assertJsonPath('active.id', $timer)->assertJsonPath('settings.monthly_budget', 750)
                ->assertJsonMissingPath('sessions')->assertJsonMissingPath('month')->assertJsonMissingPath('week');
            $sessionQueries = array_filter(array_column(DB::getQueryLog(), 'query'),
                static fn (string $sql) => str_contains($sql, 'cooling_sessions'));
        } finally {
            DB::disableQueryLog();
        }
        $this->assertCount(1, $sessionQueries);
        $this->assertStringContainsString('active_slot', reset($sessionQueries));
    }

    public function test_completed_changes_invalidate_the_summary_even_in_the_same_second(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 18:00:00', 'Asia/Manila'));
        $empty = $this->getJson('/api/state')->assertOk()->json('summary_key');
        $input = self::SETTINGS + [
            'started_at' => '2026-12-17T12:00', 'ended_at' => '2026-12-17T13:00',
        ];
        $id = $this->createWithPreview($input)->assertCreated()->json('id');

        $created = $this->poll($empty)->assertOk()
            ->assertJsonPath('sessions_count', 1)->assertJsonPath('sessions.0.id', $id)->json('summary_key');
        $this->assertNotSame($empty, $created);
        $this->updateWithPreview($id, $input + ['notes' => 'After lunch'])->assertOk();

        $edited = $this->poll($created)->assertOk()->assertJsonPath('sessions.0.notes', 'After lunch')->json('summary_key');
        $this->assertNotSame($created, $edited);
        $this->removeWithRevision($id)->assertNoContent();
        $deleted = $this->poll($edited)->assertOk()->assertJsonPath('sessions_count', 0)->json('summary_key');
        $this->assertNotSame($edited, $deleted);

        $timer = $this->postJson('/api/sessions/start', self::SETTINGS)->assertCreated()->json('id');
        $this->travel(1)->hours();
        $this->postJson('/api/sessions/'.$timer.'/stop')->assertOk();
        $this->poll($deleted)->assertOk()->assertJsonPath('sessions_count', 1)->assertJsonPath('sessions.0.id', $timer);
    }

    public function test_refresh_returns_new_totals_at_philippine_midnight_without_a_write(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30 23:59:00', 'Asia/Manila'));
        $this->record(CarbonImmutable::now()->subHours(2));
        $before = $this->getJson('/api/state')->assertOk()->json();
        $this->assertGreaterThan(0, $before['today']['kwh']);

        $this->travel(2)->minutes();
        $after = $this->poll($before['summary_key'])->assertOk()
            ->assertJsonPath('history_revision', $before['history_revision'])
            ->assertJsonPath('today.kwh', 0)->assertJsonPath('month.kwh', 0)
            ->assertJsonPath('week.6.date', '2026-12-01');
        $this->assertNotSame($before['summary_key'], $after->json('summary_key'));
    }
}
