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
