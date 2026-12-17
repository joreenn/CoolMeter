<?php

namespace Tests\Feature;

use App\Models\CoolingSession;
use App\Models\CoolingSetting;
use App\Models\User;
use App\Services\EnergyEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RateSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const TARIFF_FIELDS = ['rate', 'rate_from', 'rate_until', 'rate_source', 'rate_source_url', 'rate_status'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 3)->setTime(18, 0, 0));
        config(['journal.require_login' => true]);
        $this->actingAs(User::factory()->create());
    }

    private function entry(array $changes = []): array
    {
        return array_replace([
            'started_at' => '2026-12-03T10:00:00',
            'ended_at' => '2026-12-03T11:00:00',
            'eco_at' => null,
            'eco_changes' => [],
            'temperature' => 26,
            'temperature_changes' => [],
            'room_heat' => 'warm',
            'fan' => 'low',
            'notes' => null,
        ], $changes);
    }

    private function tariff(array $changes = []): array
    {
        return array_replace([
            'rate' => 14.1234,
            'rate_from' => '2026-12-11',
            'rate_until' => '2027-01-10',
        ], $changes);
    }

    private function putTariff(array $changes, ?array $original = null): \Illuminate\Testing\TestResponse
    {
        return $this->putCoolingSettings($changes, $original, '/api/rate');
    }

    private function tariffFields(array $settings): array
    {
        return array_intersect_key($settings, array_flip(self::TARIFF_FIELDS));
    }

    private function legacyTariff(): array
    {
        return [
            'rate' => 13.33,
            'rate_from' => '2026-10-11',
            'rate_until' => '2026-11-10',
            'rate_source' => 'News Fort reporting Davao Light’s October 2026 advisory',
            'rate_source_url' => 'https://www.newsfortph.com/local-news/davao-light-residential-rate-rises-by-0-09-per-kwh-for-october-billing',
            'rate_status' => 'reported',
        ];
    }

    public function test_default_tariff_is_the_reported_november_billing_rate(): void
    {
        $settings = $this->getJson('/api/state')->assertOk()->json('settings');
        $this->assertEqualsWithDelta(13.48, $settings['rate'], 0.000001);
        $this->assertSame('2026-11-11', $settings['rate_from']);
        $this->assertSame('2026-12-10', $settings['rate_until']);
        $this->assertSame('reported', $settings['rate_status']);
        $this->assertStringContainsString('Mindanao Times', $settings['rate_source']);
        $this->assertSame('https://www.mindanaotimes.com.ph/dlpc-november-rate-up-now-p13-48-per-kwh/', $settings['rate_source_url']);
        $quote = $this->postJson('/api/estimate', $this->entry())->assertOk();
        $quote->assertJsonPath('rate_outside_period', false);
        $this->assertEqualsWithDelta(13.48, $quote->json('rate'), 0.000001);
        $this->assertEqualsWithDelta(0.79 * 13.48, $quote->json('cost'), 0.000001);
    }

    public function test_manual_rate_applies_to_new_previews_saved_sessions_and_timers(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18));
        $this->putTariff($this->tariff())->assertOk()->assertJsonPath('rate_status', 'manual');
        $entry = $this->entry(['started_at' => '2026-12-18T10:00', 'ended_at' => '2026-12-18T11:00']);
        $quote = $this->postJson('/api/estimate', $entry)->assertOk();
        $this->assertEqualsWithDelta(14.1234, $quote->json('rate'), 0.000001);
        $saved = $this->postJson('/api/sessions', $entry + ['preview_token' => $quote->json('preview_token')])
            ->assertCreated();
        $this->assertEqualsWithDelta(14.1234, $saved->json('assumptions.rate'), 0.000001);
        $this->assertEqualsWithDelta($quote->json('cost'), $saved->json('estimate.cost'), 0.000001);
        $started = $this->postJson('/api/sessions/start', ['temperature' => 26, 'room_heat' => 'warm', 'fan' => 'low'])
            ->assertCreated();
        $this->assertEqualsWithDelta(14.1234, $started->json('assumptions.rate'), 0.000001);
    }

    public function test_backdated_estimates_use_the_saved_period_and_past_entries_do_not_hide_todays_rate(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18));
        $this->putTariff($this->tariff())->assertOk();

        $october = $this->entry(['started_at' => '2026-11-10T23:00', 'ended_at' => '2026-11-11T00:00']);
        $this->postJson('/api/estimate', $october)->assertOk()
            ->assertJsonPath('rate', 13.33)->assertJsonPath('rate_outside_period', false);
        $this->postJson('/api/estimate', $this->entry())->assertOk()
            ->assertJsonPath('rate', 13.48)->assertJsonPath('rate_outside_period', false);

        $this->putTariff(['rate' => 12.75, 'rate_from' => '2026-10-11', 'rate_until' => '2026-11-10'])->assertOk();
        $quote = $this->postJson('/api/estimate', $october)->assertOk()
            ->assertJsonPath('rate', 12.75)->assertJsonPath('rate_outside_period', false);
        $this->postJson('/api/sessions', $october + ['preview_token' => $quote->json('preview_token')])
            ->assertCreated()->assertJsonPath('assumptions.rate', 12.75)->assertJsonPath('estimate.cost', 10.0725);
        $this->postJson('/api/estimate', $this->entry([
            'started_at' => '2026-11-10T23:00', 'ended_at' => '2026-11-11T00:01',
        ]))->assertOk()->assertJsonPath('rate', 12.75)->assertJsonPath('rate_outside_period', true);

        $this->getJson('/api/state')->assertOk()->assertJsonPath('settings.rate', 12.75)
            ->assertJsonPath('overview_rate.rate', 14.1234);
        $this->postJson('/api/sessions/start', ['temperature' => 26, 'room_heat' => 'warm', 'fan' => 'low'])
            ->assertCreated()->assertJsonPath('assumptions.rate', 14.1234);

        $this->getJson('/api/rates')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(3)->assertJsonPath('0.rate', 14.1234)->assertJsonPath('1.rate', 13.48)
            ->assertJsonPath('2.rate', 12.75);
        $this->postJson('/api/estimate', $this->entry([
            'started_at' => '2026-10-10T10:00', 'ended_at' => '2026-10-10T11:00',
        ]))->assertOk()->assertJsonPath('rate', 12.75)->assertJsonPath('rate_outside_period', true);
    }

    public function test_newest_matching_rate_is_used_for_overlapping_saved_periods(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18));
        $this->putTariff(['rate' => 15, 'rate_from' => '2026-11-20', 'rate_until' => '2026-12-04'])->assertOk();
        $this->putTariff(['rate' => 16, 'rate_from' => '2026-11-25', 'rate_until' => '2026-12-08'])->assertOk();
        $this->putTariff($this->tariff())->assertOk();

        $this->postJson('/api/estimate', $this->entry())->assertOk()
            ->assertJsonPath('rate', 16)->assertJsonPath('rate_outside_period', false);
        $this->postJson('/api/estimate', $this->entry([
            'started_at' => '2026-11-21T10:00', 'ended_at' => '2026-11-21T11:00',
        ]))->assertOk()->assertJsonPath('rate', 15)->assertJsonPath('rate_outside_period', false);
    }

    public function test_rate_change_preserves_saved_running_and_already_reviewed_estimates(): void
    {
        $pastId = $this->createWithPreview($this->entry())->assertCreated()->json('id');
        $past = CoolingSession::findOrFail($pastId);
        $pastRecord = $past->getRawOriginal();
        $reviewData = $this->entry(['started_at' => '2026-12-03T12:00:00', 'ended_at' => '2026-12-03T13:00:00']);
        $quote = $this->postJson('/api/estimate', $reviewData)->assertOk()->json();
        $activeId = $this->postJson('/api/sessions/start', ['temperature' => 26, 'room_heat' => 'warm', 'fan' => 'low'])
            ->assertCreated()->json('id');
        $activeRecord = CoolingSession::findOrFail($activeId)->getRawOriginal();

        $this->putTariff(['rate' => 19.8765])->assertOk();
        $this->postJson('/api/estimate', $reviewData)->assertOk()->assertJsonPath('rate', 19.8765);
        $this->assertSame($pastRecord, CoolingSession::findOrFail($pastId)->getRawOriginal());
        $this->assertSame($activeRecord, CoolingSession::findOrFail($activeId)->getRawOriginal());
        $this->assertEqualsWithDelta(13.48, $this->getJson('/api/state')->json('active.assumptions.rate'), 0.000001);
        $savedReview = $this->postJson('/api/sessions', $reviewData + ['preview_token' => $quote['preview_token']])->assertCreated();
        $this->assertEqualsWithDelta($quote['cost'], $savedReview->json('estimate.cost'), 0.000001);
        $this->assertEqualsWithDelta(13.48, $savedReview->json('assumptions.rate'), 0.000001);
        $this->postJson('/api/estimate', $this->entry() + ['session_id' => $pastId, 'revision' => $past->revision])
            ->assertOk()->assertJsonPath('rate', 13.48);

        $this->travel(1)->hours();
        $stopped = $this->postJson('/api/sessions/'.$activeId.'/stop')->assertOk();
        $this->assertEqualsWithDelta(13.48, $stopped->json('estimate.rate'), 0.000001);
        $this->assertEqualsWithDelta(0.79 * 13.48, $stopped->json('estimate.cost'), 0.000001);
        $this->assertSame($pastRecord, CoolingSession::findOrFail($pastId)->getRawOriginal());
        $this->assertEqualsWithDelta(19.8765, CoolingSetting::current()['rate'], 0.000001);
    }

    public function test_tariff_update_preserves_power_budget_and_other_settings_even_if_extra_fields_are_sent(): void
    {
        $before = array_replace(CoolingSetting::current(), ['normal_watts' => 850, 'eco_watts' => 500, 'monthly_budget' => 1200]);
        CoolingSetting::create(['id' => 1, 'values' => $before]);
        $this->putTariff($this->tariff() + [
            'normal_watts' => 1250, 'eco_watts' => 50, 'cooldown_minutes' => 120,
            'uncertainty_percent' => 80, 'temperature_percent_per_degree' => 10,
            'monthly_budget' => 0, 'model' => 'Another AC', 'rated_watts' => 1,
            'rate_source' => 'Untrusted source', 'rate_source_url' => 'https://example.test', 'rate_status' => 'reported',
        ])->assertOk()->assertJsonPath('rate_status', 'manual');

        $after = CoolingSetting::current();
        $withoutTariff = array_diff_key($before, array_flip(self::TARIFF_FIELDS));
        $this->assertSame($withoutTariff, array_diff_key($after, array_flip(self::TARIFF_FIELDS)));
        $this->assertSame('Your manually entered Davao Light rate', $after['rate_source']);
        $this->assertSame('https://www.davaolight.com/customer-services/faqs-rates', $after['rate_source_url']);
    }

    public function test_power_only_settings_update_preserves_the_entire_tariff(): void
    {
        $this->putTariff($this->tariff())->assertOk();
        $before = $this->tariffFields(CoolingSetting::current());
        $this->putCoolingSettings([
            'normal_watts' => 800, 'eco_watts' => 450, 'cooldown_minutes' => 15,
            'uncertainty_percent' => 40, 'temperature_percent_per_degree' => 4, 'monthly_budget' => 1500,
        ])->assertOk()->assertJsonPath('normal_watts', 800)->assertJsonPath('monthly_budget', 1500);
        $this->assertSame($before, $this->tariffFields(CoolingSetting::current()));
    }

    public function test_legacy_full_settings_update_can_still_change_rate_and_power_together(): void
    {
        $payload = array_replace(CoolingSetting::current(), $this->tariff(), ['normal_watts' => 900]);
        $this->putCoolingSettings($payload)->assertOk()->assertJsonPath('normal_watts', 900)
            ->assertJsonPath('rate_status', 'manual');
        $this->assertEqualsWithDelta(14.1234, CoolingSetting::current()['rate'], 0.000001);
        $this->assertSame('2027-01-10', CoolingSetting::current()['rate_until']);
    }

    public function test_power_and_budget_edits_from_two_devices_are_both_kept(): void
    {
        $original = $this->getJson('/api/state')->assertOk()->json('settings');

        $this->putCoolingSettings(['normal_watts' => '850'], $original)->assertOk();

        $this->actingAs(User::factory()->create())
            ->putCoolingSettings([
                'monthly_budget' => '1500',
                'normal_watts' => (string) $original['normal_watts'],
            ], $original)
            ->assertOk()
            ->assertJsonPath('normal_watts', 850)
            ->assertJsonPath('monthly_budget', 1500);
    }

    public function test_conflicting_setting_rejects_the_whole_save_until_the_member_reviews_it(): void
    {
        $original = $this->getJson('/api/state')->assertOk()->json('settings');
        $this->putCoolingSettings(['normal_watts' => 850], $original)->assertOk();

        $this->actingAs(User::factory()->create())
            ->putCoolingSettings(['normal_watts' => 900, 'monthly_budget' => 1500], $original)
            ->assertConflict()
            ->assertJsonPath('conflicts.normal_watts', 850);
        $this->assertSame(850, CoolingSetting::current()['normal_watts']);
        $this->assertSame($original['monthly_budget'], CoolingSetting::current()['monthly_budget']);

        $this->putCoolingSettings(['normal_watts' => 850, 'monthly_budget' => 1500], $original)
            ->assertOk()->assertJsonPath('normal_watts', 850)->assertJsonPath('monthly_budget', 1500);
    }

    public function test_old_forms_without_original_values_cannot_overwrite_settings(): void
    {
        $original = CoolingSetting::current();
        $this->putCoolingSettings(['normal_watts' => 850], $original)->assertOk();

        $this->putJson('/api/settings', ['normal_watts' => 670])->assertConflict()
            ->assertJsonPath('message', 'Reload CoolMeter before saving these settings.');
        $this->putJson('/api/rate', $this->tariff())->assertConflict();
        $this->assertSame(850, CoolingSetting::current()['normal_watts']);
        $this->assertSame($original['rate'], CoolingSetting::current()['rate']);
    }

    public function test_rate_edits_check_the_same_field_and_validate_the_merged_billing_period(): void
    {
        $original = CoolingSetting::current();
        $this->putTariff(['rate' => '14.1234', 'rate_from' => '2026-12-01'], $original)->assertOk();

        $this->putTariff(['rate' => '15.4321'], $original)->assertConflict()
            ->assertJsonPath('conflicts.rate', 14.1234);
        $this->putTariff(['rate_until' => '2026-11-30'], $original)->assertUnprocessable()
            ->assertJsonValidationErrors(['rate_until']);

        $this->putTariff(['rate_until' => '2026-12-31'], $original)->assertOk()
            ->assertJsonPath('rate', 14.1234)
            ->assertJsonPath('rate_from', '2026-12-01')
            ->assertJsonPath('rate_until', '2026-12-31');
    }

    public function test_rate_accepts_the_supported_bounds_and_four_decimal_precision(): void
    {
        $rates = [0.01, '13.1234', 100, str_pad('13.1234', 16, '0', STR_PAD_LEFT)];
        foreach ($rates as $rate) {
            $this->putTariff($this->tariff(['rate' => $rate]))->assertOk();
            $this->assertEqualsWithDelta((float) $rate, (float) CoolingSetting::current()['rate'], 0.0000001);
        }
    }

    public function test_overlong_rate_input_cannot_change_tariff_or_power_settings(): void
    {
        CoolingSetting::create(['id' => 1, 'values' => CoolingSetting::current()]);
        $before = CoolingSetting::findOrFail(1)->getRawOriginal();
        $tariff = $this->tariff(['rate' => str_pad('13.1234', 17, '0', STR_PAD_LEFT)]);
        $updates = [
            '/api/rate' => $tariff,
            '/api/settings' => array_replace(CoolingSetting::current(), $tariff, ['normal_watts' => 900]),
        ];

        foreach ($updates as $path => $payload) {
            $this->putCoolingSettings($payload, path: $path)->assertUnprocessable()->assertJsonValidationErrors(['rate']);
            $this->assertSame($before, CoolingSetting::findOrFail(1)->getRawOriginal());
        }
    }

    public function test_invalid_tariff_input_cannot_partially_change_settings(): void
    {
        CoolingSetting::create(['id' => 1, 'values' => CoolingSetting::current()]);
        $before = CoolingSetting::findOrFail(1)->getRawOriginal();
        $invalid = [
            [], ['rate_until' => '2026-11-10'],
            $this->tariff(['rate' => 0]), $this->tariff(['rate' => -1]),
            $this->tariff(['rate' => 100.0001]), $this->tariff(['rate' => 0.0099]),
            $this->tariff(['rate' => '13.12345']), $this->tariff(['rate' => 'invalid']),
            $this->tariff(['rate_from' => '2026-13-01']), $this->tariff(['rate_until' => '2026-12-10']),
            $this->tariff(['rate_until' => null]),
        ];
        foreach ($invalid as $payload) {
            $this->putTariff($payload)->assertUnprocessable();
            $this->assertSame($before, CoolingSetting::findOrFail(1)->getRawOriginal());
        }
    }

    public function test_rate_endpoint_requires_journal_login(): void
    {
        auth()->forgetGuards();
        $this->putJson('/api/rate', $this->tariff())->assertUnauthorized();
        $this->getJson('/api/rates')->assertUnauthorized();
        $this->assertDatabaseCount('cooling_settings', 0);
    }

    public function test_reported_rate_migration_updates_only_the_known_tariff_and_preserves_sessions(): void
    {
        $before = array_replace(CoolingSetting::current(), $this->legacyTariff(), [
            'normal_watts' => 888, 'monthly_budget' => 1200, 'custom_setting' => 'keep me',
        ]);
        CoolingSetting::create(['id' => 1, 'values' => $before]);
        $entry = $this->entry();
        CoolingSession::create($entry + [
            'assumptions' => $before, 'estimate' => app(EnergyEstimator::class)->calculate($entry, $before),
        ]);
        CoolingSession::create([
            'started_at' => now(), 'active_slot' => 1, 'temperature' => 26,
            'room_heat' => 'warm', 'fan' => 'low', 'assumptions' => $before,
        ]);
        $sessions = DB::table('cooling_sessions')->orderBy('id')->get()->all();
        $migration = require database_path('migrations/2026_12_03_000001_update_reported_davao_light_rate.php');
        $migration->up();

        $after = CoolingSetting::current();
        $this->assertEqualsWithDelta(13.48, $after['rate'], 0.000001);
        $this->assertSame('2026-11-11', $after['rate_from']);
        $this->assertSame('2026-12-10', $after['rate_until']);
        $this->assertSame('reported', $after['rate_status']);
        $this->assertSame(config('cooling.rate_source_url'), $after['rate_source_url']);
        $this->assertSame(array_diff_key($before, array_flip(self::TARIFF_FIELDS)), array_diff_key($after, array_flip(self::TARIFF_FIELDS)));
        $this->assertEquals($sessions, DB::table('cooling_sessions')->orderBy('id')->get()->all());
        $migration->up();
        $this->assertSame($after, CoolingSetting::current());
    }

    public function test_reported_rate_migration_preserves_manual_custom_and_newer_tariffs(): void
    {
        $migration = require database_path('migrations/2026_12_03_000001_update_reported_davao_light_rate.php');
        $customizations = [
            ['rate_status' => 'manual'],
            ['rate' => 15.4321],
            ['rate_from' => '2026-12-11', 'rate_until' => '2027-01-10'],
            ['rate_source' => 'A different report selected by the household'],
        ];
        foreach ($customizations as $customization) {
            $values = array_replace(CoolingSetting::current(), $this->legacyTariff(), $customization, ['normal_watts' => 888]);
            CoolingSetting::updateOrCreate(['id' => 1], ['values' => $values]);
            $before = CoolingSetting::findOrFail(1)->getRawOriginal();
            $migration->up();
            $this->assertSame($before, CoolingSetting::findOrFail(1)->getRawOriginal());
        }
    }
}
