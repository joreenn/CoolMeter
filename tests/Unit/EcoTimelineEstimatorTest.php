<?php

namespace Tests\Unit;

use App\Services\EnergyEstimator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class EcoTimelineEstimatorTest extends TestCase
{
    private const SETTINGS = [
        'rated_watts' => 1030,
        'max_watts' => 1250,
        'normal_watts' => 670,
        'eco_watts' => 500,
        'cooldown_minutes' => 0,
        'uncertainty_percent' => 35,
        'temperature_percent_per_degree' => 5,
        'rate' => 10,
        'rate_from' => '2026-11-01',
        'rate_until' => '2026-11-30',
        'version' => 'test',
    ];

    private function input(array $overrides = []): array
    {
        return array_replace([
            'started_at' => '2026-11-24T12:00',
            'ended_at' => '2026-11-24T16:00',
            'room_heat' => 'warm',
            'temperature' => 26,
            'eco_at' => null,
        ], $overrides);
    }

    public function test_multiple_eco_periods_are_added_without_losing_earlier_periods(): void
    {
        $estimate = (new EnergyEstimator())->calculate($this->input([
            'eco_changes' => [
                ['at' => '2026-11-24T13:00', 'enabled' => true],
                ['at' => '2026-11-24T14:00', 'enabled' => false],
                ['at' => '2026-11-24T15:00', 'enabled' => true],
            ],
        ]), self::SETTINGS);

        $this->assertSame(2.34, $estimate['kwh']);
        $this->assertSame(23.4, $estimate['cost']);
        $this->assertSame(120.0, $estimate['eco_minutes']);
        $this->assertSame([['temperature' => 26, 'hours' => 4.0, 'kwh' => 2.34, 'cost' => 23.4]], $estimate['temperature_breakdown']);
    }

    public function test_eco_toggles_temperature_and_cooldown_split_independently_across_midnight(): void
    {
        $input = $this->input([
            'started_at' => '2026-11-24T23:30',
            'ended_at' => '2026-11-25T01:30',
            'temperature_changes' => [
                ['at' => '2026-11-24T23:40', 'temperature' => 25],
                ['at' => '2026-11-25T00:00', 'temperature' => 27],
                ['at' => '2026-11-25T01:00', 'temperature' => 26],
            ],
            'eco_changes' => [
                ['at' => '2026-11-24T23:35', 'enabled' => true],
                ['at' => '2026-11-25T00:10', 'enabled' => false],
                ['at' => '2026-11-25T00:40', 'enabled' => true],
                ['at' => '2026-11-25T01:10', 'enabled' => false],
            ],
        ]);
        $settings = array_replace(self::SETTINGS, ['cooldown_minutes' => 20]);
        $calculator = new EnergyEstimator();
        $full = $calculator->calculate($input, $settings);
        $clipped = $calculator->calculate($input, $settings,
            CarbonImmutable::parse('2026-11-25T00:00+08:00'),
            CarbonImmutable::parse('2026-11-25T01:00+08:00'));

        $this->assertEqualsWithDelta(1.29325, $full['kwh'], 0.000001);
        $this->assertSame(20.0, $full['cooldown_minutes']);
        $this->assertSame(65.0, $full['eco_minutes']);
        $this->assertSame([25, 26, 27], array_column($full['temperature_breakdown'], 'temperature'));
        $this->assertSame(0.55575, $clipped['kwh']);
        $this->assertSame(30.0, $clipped['eco_minutes']);
        $this->assertSame(0.0, $clipped['cooldown_minutes']);
        $this->assertSame([['temperature' => 27, 'hours' => 1.0, 'kwh' => 0.55575, 'cost' => 5.5575]], $clipped['temperature_breakdown']);
    }

    public function test_legacy_single_eco_time_is_used_when_timeline_is_missing_or_null(): void
    {
        $input = $this->input(['eco_at' => '2026-11-24T13:00']);
        $calculator = new EnergyEstimator();
        $legacy = $calculator->calculate($input, self::SETTINGS);
        $nullable = $calculator->calculate($input + ['eco_changes' => null], self::SETTINGS);

        $this->assertSame(2.17, $legacy['kwh']);
        $this->assertSame(180.0, $legacy['eco_minutes']);
        $this->assertSame($legacy, $nullable);
    }

    public function test_explicit_empty_timeline_clears_legacy_eco_time(): void
    {
        $estimate = (new EnergyEstimator())->calculate($this->input([
            'eco_at' => '2026-11-24T13:00',
            'eco_changes' => [],
        ]), self::SETTINGS);

        $this->assertSame(2.68, $estimate['kwh']);
        $this->assertSame(0.0, $estimate['eco_minutes']);
    }

    public function test_events_at_start_apply_immediately_and_events_at_end_add_no_energy(): void
    {
        $calculator = new EnergyEstimator();
        $onAtStart = $calculator->calculate($this->input([
            'eco_changes' => [
                ['at' => '2026-11-24T12:00', 'enabled' => true],
                ['at' => '2026-11-24T16:00', 'enabled' => false],
            ],
        ]), self::SETTINGS);
        $onAtEnd = $calculator->calculate($this->input([
            'eco_changes' => [['at' => '2026-11-24T16:00', 'enabled' => true]],
        ]), self::SETTINGS);

        $this->assertSame(2.0, $onAtStart['kwh']);
        $this->assertSame(240.0, $onAtStart['eco_minutes']);
        $this->assertSame(2.68, $onAtEnd['kwh']);
        $this->assertSame(0.0, $onAtEnd['eco_minutes']);
    }

    public function test_legacy_temperature_assumptions_stay_unchanged_with_eco_toggles(): void
    {
        $settings = self::SETTINGS;
        unset($settings['temperature_percent_per_degree']);
        $estimate = (new EnergyEstimator())->calculate($this->input([
            'temperature' => 25,
            'temperature_changes' => [['at' => '2026-11-24T14:00', 'temperature' => 27]],
            'eco_changes' => [
                ['at' => '2026-11-24T13:00', 'enabled' => true],
                ['at' => '2026-11-24T14:00', 'enabled' => false],
                ['at' => '2026-11-24T15:00', 'enabled' => true],
            ],
        ]), $settings);

        $this->assertSame(2.34, $estimate['kwh']);
        $this->assertSame([1.17, 1.17], array_column($estimate['temperature_breakdown'], 'kwh'));
    }
}
