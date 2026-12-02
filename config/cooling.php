<?php
return [
    'model' => 'LG LA100ENT', 'rated_watts' => 1030, 'max_watts' => 1250,
    // Modelling assumptions, not measured LG performance. Eco savings are not presumed.
    'normal_watts' => 670, 'eco_watts' => 670, 'cooldown_minutes' => 20, 'uncertainty_percent' => 35,
    'temperature_percent_per_degree' => 5, 'monthly_budget' => 0,
    'rate' => 13.48, 'rate_from' => '2026-11-11', 'rate_until' => '2026-12-10',
    'rate_source' => 'Mindanao Times reporting Davao Light’s November 2026 advisory',
    'rate_source_url' => 'https://www.mindanaotimes.com.ph/dlpc-november-rate-up-now-p13-48-per-kwh/',
    'rate_status' => 'reported', 'version' => '1.1',
];
