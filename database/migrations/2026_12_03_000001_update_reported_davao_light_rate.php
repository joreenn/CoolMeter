<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $row = DB::table('cooling_settings')->where('id', 1)->lockForUpdate()->first();
            if (!$row) {
                return;
            }
            $values = json_decode($row->values, true);
            if (!is_array($values)
                || !is_numeric($values['rate'] ?? null) || (float) $values['rate'] !== 13.33
                || ($values['rate_from'] ?? null) !== '2026-10-11'
                || ($values['rate_until'] ?? null) !== '2026-11-10') {
                return;
            }
            $knownSource = [
                'rate_status' => 'reported',
                'rate_source' => 'News Fort reporting Davao Light’s October 2026 advisory',
                'rate_source_url' => 'https://www.newsfortph.com/local-news/davao-light-residential-rate-rises-by-0-09-per-kwh-for-october-billing',
            ];
            foreach ($knownSource as $key => $expected) {
                if (array_key_exists($key, $values) && $values[$key] !== $expected) {
                    return;
                }
            }
            // Update only the superseded reported tariff. Household overrides and
            // every session's saved assumptions remain unchanged.
            $values = array_replace($values, [
                'rate' => 13.48,
                'rate_from' => '2026-11-11',
                'rate_until' => '2026-12-10',
                'rate_source' => 'Mindanao Times reporting Davao Light’s November 2026 advisory',
                'rate_source_url' => 'https://www.mindanaotimes.com.ph/dlpc-november-rate-up-now-p13-48-per-kwh/',
                'rate_status' => 'reported',
            ]);
            DB::table('cooling_settings')->where('id', 1)->update([
                'values' => json_encode($values, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        // Keep the household's current tariff when rolling back application code.
    }
};
