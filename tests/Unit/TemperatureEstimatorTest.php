<?php

namespace Tests\Unit;

use App\Services\EnergyEstimator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class TemperatureEstimatorTest extends TestCase
{
    private const SETTINGS = [
        'rated_watts' => 1030,
        'max_watts' => 1250,
        'normal_watts' => 800,
        'eco_watts' => 600,
        'cooldown_minutes' => 20,
        'uncertainty_percent' => 35,
        'temperature_percent_per_degree' => 5,
        'rate' => 10,
        'rate_from' => '2026-10-01',
        'rate_until' => '2026-10-31',
        'version' => 'test',
    ];

    public function test_cooldown_eco_and_temperature_transitions_are_independent(): void
    {
        $estimate = (new EnergyEstimator())->calculate([
            'started_at' => '2026-10-29T18:00',
            'eco_at' => '2026-10-29T19:00',
            'ended_at' => '2026-10-29T21:00',
            'room_heat' => 'warm',
            'temperature' => 26,
            'temperature_changes' => [
                ['at' => '2026-10-29T18:10', 'temperature' => 25],
                ['at' => '2026-10-29T19:30', 'temperature' => 27],
                ['at' => '2026-10-29T20:30', 'temperature' => 26],
            ],
        ], self::SETTINGS);

        $this->assertEqualsWithDelta(2.088333, $estimate['kwh'], 0.000001);
        $this->assertEqualsWithDelta(20.8833, $estimate['cost'], 0.0001);
        $this->assertSame(20.0, $estimate['cooldown_minutes']);
        $this->assertSame(120.0, $estimate['eco_minutes']);
        $this->assertSame([25, 26, 27], array_column($estimate['temperature_breakdown'], 'temperature'));
        $this->assertEqualsWithDelta(1.046667, $estimate['temperature_breakdown'][0]['kwh'], 0.000001);
        $this->assertEqualsWithDelta(0.471667, $estimate['temperature_breakdown'][1]['kwh'], 0.000001);
        $this->assertEqualsWithDelta(0.57, $estimate['temperature_breakdown'][2]['kwh'], 0.000001);
    }

    public function test_night_clip_uses_the_temperature_set_before_midnight(): void
    {
        $estimate = (new EnergyEstimator())->calculate([
            'started_at' => '2026-10-29T15:00:00Z',
            'eco_at' => '2026-10-29T15:45:00Z',
            'ended_at' => '2026-10-29T17:00:00Z',
            'room_heat' => 'warm',
            'temperature' => 26,
            'temperature_changes' => [['at' => '2026-10-29T23:30+08:00', 'temperature' => 27]],
        ], self::SETTINGS, CarbonImmutable::parse('2026-10-30T00:00+08:00'), CarbonImmutable::parse('2026-10-30T00:30+08:00'));

        $this->assertSame([['temperature' => 27, 'hours' => 0.5, 'kwh' => 0.285, 'cost' => 2.85]], $estimate['temperature_breakdown']);
        $this->assertSame(30.0, $estimate['eco_minutes']);
        $this->assertSame(0.0, $estimate['cooldown_minutes']);
    }

    public function test_legacy_assumptions_preserve_energy_even_with_a_temperature_timeline(): void
    {
        $legacy = self::SETTINGS;
        unset($legacy['temperature_percent_per_degree']);
        $estimate = (new EnergyEstimator())->calculate([
            'started_at' => '2026-10-29T18:00',
            'ended_at' => '2026-10-29T20:00',
            'room_heat' => 'warm',
            'temperature' => 24,
            'temperature_changes' => [['at' => '2026-10-29T19:00', 'temperature' => 28]],
        ], $legacy);

        $this->assertSame(1.676667, $estimate['kwh']);
        $this->assertSame([24, 28], array_column($estimate['temperature_breakdown'], 'temperature'));
    }

    public function test_adjustment_respects_the_unit_maximum_and_minimum_settled_power(): void
    {
        $input = [
            'started_at' => '2026-10-29T18:00',
            'ended_at' => '2026-10-29T19:00',
            'room_heat' => 'warm',
            'temperature' => 16,
            'temperature_changes' => [['at' => '2026-10-29T18:30', 'temperature' => 30]],
        ];
        $settings = array_replace(self::SETTINGS, [
            'normal_watts' => 1200,
            'cooldown_minutes' => 0,
            'temperature_percent_per_degree' => 25,
        ]);
        $estimate = (new EnergyEstimator())->calculate($input, $settings);

        $this->assertSame(0.625, $estimate['temperature_breakdown'][0]['kwh']);
        $this->assertSame(0.025, $estimate['temperature_breakdown'][1]['kwh']);
        $this->assertSame(0.65, $estimate['kwh']);
        $this->assertLessThanOrEqual(1.25, $estimate['high_kwh']);
    }
}
