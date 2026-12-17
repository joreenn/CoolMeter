<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class EnergyEstimator
{
    private const REFERENCE_TEMPERATURE = 26;

    public function calculate(array $input, array $settings, ?CarbonImmutable $clipStart = null, ?CarbonImmutable $clipEnd = null): array
    {
        $start = CarbonImmutable::parse($input['started_at'], 'Asia/Manila')->setTimezone('Asia/Manila');
        $end = CarbonImmutable::parse($input['ended_at'], 'Asia/Manila')->setTimezone('Asia/Manila');
        $startTime = $start->timestamp;
        $endTime = $end->timestamp;
        $from = max($startTime, $clipStart?->timestamp ?? $startTime);
        $to = min($endTime, $clipEnd?->timestamp ?? $endTime);

        $roomFactor = ['comfortable' => 0.5, 'warm' => 1, 'hot' => 1.5][$input['room_heat']];
        $coolUntil = $startTime + (int) round($settings['cooldown_minutes'] * $roomFactor * 60);
        $ecoEnabled = false;
        $ecoChanges = [];
        if (isset($input['eco_changes'])) {
            foreach ($input['eco_changes'] as $change) {
                $changedAt = CarbonImmutable::parse($change['at'], 'Asia/Manila')->timestamp;
                if ($changedAt >= $startTime && $changedAt < $endTime) {
                    $ecoChanges[$changedAt] = (bool) $change['enabled'];
                }
            }
        } elseif (!empty($input['eco_at'])) {
            // Older sessions contain one Eco-on time instead of a timeline.
            $ecoTime = CarbonImmutable::parse($input['eco_at'], 'Asia/Manila')->timestamp;
            $ecoEnabled = $ecoTime <= $startTime;
            if ($ecoTime > $startTime && $ecoTime < $endTime) {
                $ecoChanges[$ecoTime] = true;
            }
        }

        $temperature = (int) ($input['temperature'] ?? self::REFERENCE_TEMPERATURE);
        $temperatureChanges = [];
        foreach ($input['temperature_changes'] ?? [] as $change) {
            $changedAt = CarbonImmutable::parse($change['at'], 'Asia/Manila')->timestamp;
            if ($changedAt >= $startTime && $changedAt < $endTime) {
                $temperatureChanges[$changedAt] = (int) $change['temperature'];
            }
        }

        $points = [$startTime, $endTime, min($endTime, $coolUntil),
            ...array_keys($temperatureChanges), ...array_keys($ecoChanges)];
        $points = array_unique($points);
        sort($points);

        $kwh = 0;
        $coolMinutes = 0;
        $ecoMinutes = 0;
        $byTemperature = [];
        $rate = (float) $settings['rate'];
        $maxWatts = $settings['max_watts'];
        $temperatureEffect = (float) ($settings['temperature_percent_per_degree'] ?? 0) / 100;
        $segmentCount = count($points) - 1;

        for ($index = 0; $index < $segmentCount; $index++) {
            $segmentStart = $points[$index];
            $temperature = $temperatureChanges[$segmentStart] ?? $temperature;
            $ecoEnabled = $ecoChanges[$segmentStart] ?? $ecoEnabled;
            $segmentFrom = max($from, $segmentStart);
            $segmentTo = min($to, $points[$index + 1]);
            if ($segmentTo <= $segmentFrom) {
                continue;
            }

            $seconds = $segmentTo - $segmentFrom;
            $cooling = $segmentFrom < $coolUntil;
            $isEco = $ecoEnabled;
            $watts = $cooling ? $settings['rated_watts'] : $settings[$isEco ? 'eco_watts' : 'normal_watts'];
            if (!$cooling && $temperatureEffect > 0) {
                $watts = max(50, $watts * (1 + $temperatureEffect * (self::REFERENCE_TEMPERATURE - $temperature)));
            }

            $energy = min($watts, $maxWatts) / 1000 * $seconds / 3600;
            $kwh += $energy;
            $coolMinutes += $cooling ? $seconds / 60 : 0;
            $ecoMinutes += $isEco ? $seconds / 60 : 0;
            $byTemperature[$temperature] ??= ['seconds' => 0, 'kwh' => 0];
            $byTemperature[$temperature]['seconds'] += $seconds;
            $byTemperature[$temperature]['kwh'] += $energy;
        }

        ksort($byTemperature);
        $breakdown = [];
        foreach ($byTemperature as $target => $usage) {
            $breakdown[] = [
                'temperature' => $target,
                'hours' => round($usage['seconds'] / 3600, 6),
                'kwh' => round($usage['kwh'], 6),
                'cost' => round($usage['kwh'] * $rate, 4),
            ];
        }

        $hours = max(0, $to - $from) / 3600;
        $spread = $settings['uncertainty_percent'] / 100;
        $low = max(0, $kwh * (1 - $spread));
        $high = min($maxWatts / 1000 * $hours, $kwh * (1 + $spread));
        $lastUsageDate = ($endTime > $startTime ? $end->subSecond() : $start)->toDateString();

        return [
            'kwh' => round($kwh, 6),
            'cost' => round($kwh * $rate, 4),
            'low_kwh' => round($low, 6),
            'high_kwh' => round($high, 6),
            'low_cost' => round($low * $rate, 4),
            'high_cost' => round($high * $rate, 4),
            'hours' => round($hours, 6),
            'cooldown_minutes' => round($coolMinutes, 2),
            'eco_minutes' => round($ecoMinutes, 2),
            'rate' => $rate,
            'rate_outside_period' => $start->toDateString() < $settings['rate_from'] || $lastUsageDate > $settings['rate_until'],
            'version' => $settings['version'],
            'temperature_breakdown' => $breakdown,
        ];
    }
}
