<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('rate', 7, 4);
            $table->date('rate_from');
            $table->date('rate_until');
            $table->text('rate_source');
            $table->text('rate_source_url');
            $table->string('rate_status', 12);
            $table->index(['rate_from', 'rate_until']);
        });

        // Recover dated rates from saved assumptions without changing those records.
        $rates = [];
        $remember = function (array $values) use (&$rates): void {
            $from = $values['rate_from'] ?? null;
            $until = $values['rate_until'] ?? null;
            $rate = $values['rate'] ?? null;
            if (!$this->validDate($from) || !$this->validDate($until) || $from > $until
                || !is_numeric($rate) || !is_finite((float) $rate) || $rate < 0.01 || $rate > 100) {
                return;
            }

            $key = $from.':'.$until;
            unset($rates[$key]);
            $url = $values['rate_source_url'] ?? null;
            $rates[$key] = [
                'rate' => round((float) $rate, 4),
                'rate_from' => $from,
                'rate_until' => $until,
                'rate_source' => is_string($values['rate_source'] ?? null) ? $values['rate_source'] : 'Saved session rate',
                'rate_source_url' => is_string($url) && str_starts_with($url, 'https://')
                    ? $url : 'https://www.davaolight.com/customer-services/faqs-rates',
                'rate_status' => ($values['rate_status'] ?? null) === 'reported' ? 'reported' : 'manual',
            ];
        };

        $remember([
            'rate' => 13.33, 'rate_from' => '2026-10-11', 'rate_until' => '2026-11-10',
            'rate_source' => "News Fort reporting Davao Light's October 2026 advisory",
            'rate_source_url' => 'https://www.newsfortph.com/local-news/davao-light-residential-rate-rises-by-0-09-per-kwh-for-october-billing',
            'rate_status' => 'reported',
        ]);
        $remember([
            'rate' => 13.48, 'rate_from' => '2026-11-11', 'rate_until' => '2026-12-10',
            'rate_source' => "Mindanao Times reporting Davao Light's November 2026 advisory",
            'rate_source_url' => 'https://www.mindanaotimes.com.ph/dlpc-november-rate-up-now-p13-48-per-kwh/',
            'rate_status' => 'reported',
        ]);
        $remember(config('cooling'));
        DB::table('cooling_sessions')->select('id', 'assumptions')->chunkById(250, function ($sessions) use ($remember) {
            foreach ($sessions as $session) {
                $assumptions = json_decode($session->assumptions, true);
                if (is_array($assumptions)) {
                    $remember($assumptions);
                }
            }
        });
        $saved = DB::table('cooling_settings')->where('id', 1)->value('values');
        $values = is_string($saved) ? json_decode($saved, true) : null;
        if (is_array($values)) {
            $remember(array_replace(config('cooling'), $values));
        }

        foreach (array_chunk($rates, 100) as $batch) {
            DB::table('billing_rates')->insert($batch);
        }
    }

    private function validDate(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_rates');
    }
};
