<?php

namespace Tests\Feature;

use App\Models\CoolingSession;
use App\Models\CoolingSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionTimelineTest extends TestCase
{
    use RefreshDatabase;

    private function details(): array
    {
        return ['temperature' => 26, 'fan' => 'low', 'room_heat' => 'warm'];
    }

    public function test_shared_live_session_uses_recorded_temperature_and_names(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 14)->setTime(18, 0, 12));
        $owner = User::factory()->create(['name' => 'Joren']);
        $member = User::factory()->create(['name' => 'Alex']);
        $id = $this->actingAs($owner)->postJson('/api/sessions/start', $this->details())
            ->assertCreated()->assertJsonPath('started_by_name', 'Joren')->json('id');

        $this->travel(1)->hours();
        $this->actingAs($member)->postJson("/api/sessions/$id/temperature", ['temperature' => 27])
            ->assertOk()->assertJsonPath('temperature_changes.0.at', '2026-11-14T19:00:12+08:00');
        $this->travel(1)->hour();
        $this->postJson("/api/sessions/$id/temperature", ['temperature' => 27])
            ->assertOk()->assertJsonCount(1, 'temperature_changes');

        $live = $this->getJson('/api/state')->assertOk()->json('active.live_estimate.kwh');
        $finished = $this->postJson("/api/sessions/$id/stop", [])
            ->assertOk()->assertJsonPath('stopped_by_name', 'Alex')->assertJsonPath('started_by_name', 'Joren')
            ->assertJsonPath('estimate.temperature_breakdown.1.temperature', 27);
        $this->assertEqualsWithDelta(1.4265, $live, 0.000001);
        $this->assertEqualsWithDelta($live, $finished->json('estimate.kwh'), 0.000001);
        $this->postJson("/api/sessions/$id/temperature", ['temperature' => 28])->assertConflict();
    }

    public function test_recorded_changes_after_actual_stop_are_excluded(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 14)->setTime(10, 0, 5));
        $id = $this->postJson('/api/sessions/start', $this->details())->assertCreated()->json('id');
        $this->travel(7)->hours();
        $this->postJson("/api/sessions/$id/temperature", ['temperature' => 27, 'at' => '2026-11-14T09:59'])->assertUnprocessable();
        $this->postJson("/api/sessions/$id/temperature", ['temperature' => 27, 'at' => '2026-11-14T18:00'])->assertUnprocessable();
        $this->postJson("/api/sessions/$id/temperature", ['temperature' => 27, 'at' => '2026-11-14T12:00'])->assertOk();
        $this->postJson("/api/sessions/$id/temperature", ['temperature' => 28, 'at' => '2026-11-14T16:00'])->assertOk();
        $this->putJson("/api/sessions/$id/eco", ['eco_at' => '2026-11-14T15:00'])->assertOk();
        $this->postJson("/api/sessions/$id/stop", ['ended_at' => '2026-11-14T13:00:05'])
            ->assertOk()->assertJsonCount(1, 'temperature_changes')
            ->assertJsonPath('eco_at', null)->assertJsonPath('estimate.hours', 3);
    }

    public function test_comparison_and_budget_use_only_the_current_month(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 14)->setTime(18, 0));
        $settings = array_replace(CoolingSetting::current(), ['monthly_budget' => 700]);
        $this->putJson('/api/settings', $settings)->assertOk()->assertJsonPath('monthly_budget', 700);
        $data = $this->details() + [
            'started_at' => '2026-10-31T23:00',
            'ended_at' => '2026-11-01T01:00',
            'temperature_changes' => [['at' => '2026-10-31T23:30', 'temperature' => 27]],
        ];
        $id = $this->postJson('/api/sessions', $data)->assertCreated()->json('id');
        $state = $this->getJson('/api/state')->assertOk()->assertJsonCount(1, 'temperature_comparison')
            ->assertJsonPath('temperature_comparison.0.temperature', 27)
            ->assertJsonPath('temperature_comparison.0.hours', 1);
        $this->assertEqualsWithDelta(0.6365, $state->json('month.kwh'), 0.000001);
        $this->assertSame($state->json('month.cost'), $state->json('temperature_comparison.0.cost'));

        $withoutChanges = $data;
        unset($withoutChanges['temperature_changes']);
        $this->putJson("/api/sessions/$id", $withoutChanges)->assertOk()->assertJsonCount(1, 'temperature_changes');
        $bad = array_replace($data, ['temperature_changes' => [['at' => '2026-11-01T01:00', 'temperature' => 27]]]);
        $this->putJson("/api/sessions/$id", $bad)->assertUnprocessable();
        $this->assertCount(1, CoolingSession::findOrFail($id)->temperature_changes);
    }
}
