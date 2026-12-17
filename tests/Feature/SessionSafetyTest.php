<?php

namespace Tests\Feature;

use App\Models\CoolingSession;
use App\Models\CoolingSetting;
use App\Models\User;
use App\Services\EnergyEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $brother;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 25)->setTime(18, 0, 0));
        config(['journal.require_login' => true]);
        $this->owner = User::factory()->create(['name' => 'Joren']);
        $this->brother = User::factory()->create(['name' => 'Brother']);
        $this->actingAs($this->owner);
    }

    private function entry(array $changes = []): array
    {
        return array_replace([
            'started_at' => '2026-11-25T15:00:00',
            'ended_at' => '2026-11-25T16:00:00',
            'eco_at' => null,
            'eco_changes' => [],
            'temperature' => 26,
            'temperature_changes' => [],
            'room_heat' => 'warm',
            'fan' => 'low',
            'notes' => null,
        ], $changes);
    }

    private function review(array $data, ?CoolingSession $session = null): array
    {
        $editing = $session ? ['session_id' => $session->id, 'revision' => $session->revision] : [];

        return $this->postJson('/api/estimate', $data + $editing)->assertOk()->json();
    }

    public function test_save_uses_the_rate_and_power_that_were_reviewed(): void
    {
        $data = $this->entry();
        $quote = $this->review($data);
        $this->assertEqualsWithDelta(10.6492, $quote['cost'], 0.0001);

        $this->actingAs($this->brother)->putCoolingSettings(array_replace(CoolingSetting::current(), [
            'rate' => 20,
            'normal_watts' => 900,
            'eco_watts' => 400,
            'temperature_percent_per_degree' => 8,
        ]))->assertOk();

        $saved = $this->actingAs($this->owner)->postJson('/api/sessions', $data + [
            'preview_token' => $quote['preview_token'],
        ])->assertCreated()->assertJsonPath('assumptions.normal_watts', 670);
        $this->assertEqualsWithDelta($quote['cost'], $saved->json('estimate.cost'), 0.000001);
        $this->assertEqualsWithDelta($quote['kwh'], $saved->json('estimate.kwh'), 0.000001);
        $this->assertEqualsWithDelta(13.48, $saved->json('assumptions.rate'), 0.000001);
    }

    public function test_same_second_shared_edits_cannot_overwrite_the_newer_record(): void
    {
        $id = $this->createWithPreview($this->entry())->assertCreated()->json('id');
        $original = CoolingSession::findOrFail($id);
        $ownerData = $this->entry(['notes' => 'Owner changed this']);
        $ownerQuote = $this->review($ownerData, $original);
        $brotherData = $this->entry(['notes' => 'Brother changed this']);
        $this->actingAs($this->brother);
        $brotherQuote = $this->review($brotherData, $original);

        $saved = $this->putJson('/api/sessions/'.$id, $brotherData + [
            'revision' => $original->revision,
            'preview_token' => $brotherQuote['preview_token'],
        ])->assertOk();
        $this->assertNotSame($original->revision, $saved->json('revision'));

        $this->actingAs($this->owner)->putJson('/api/sessions/'.$id, $ownerData + [
            'revision' => $original->revision,
            'preview_token' => $ownerQuote['preview_token'],
        ])->assertConflict();
        $this->assertSame('Brother changed this', CoolingSession::findOrFail($id)->notes);
        $this->assertSame($original->updated_at->toDateTimeString(), CoolingSession::findOrFail($id)->updated_at->toDateTimeString());

        $this->deleteJson('/api/sessions/'.$id, ['revision' => $original->revision])->assertConflict();
        $this->assertDatabaseHas('cooling_sessions', ['id' => $id]);
    }

    public function test_saved_edits_require_a_revision_and_a_matching_review(): void
    {
        $id = $this->createWithPreview($this->entry())->assertCreated()->json('id');
        $session = CoolingSession::findOrFail($id);
        $edit = $this->entry(['notes' => 'Reviewed correction']);
        $quote = $this->review($edit, $session);

        $this->postJson('/api/estimate', $edit + ['session_id' => $id])->assertConflict();
        $this->putJson('/api/sessions/'.$id, $edit + ['preview_token' => $quote['preview_token']])->assertConflict();
        $this->putJson('/api/sessions/'.$id, $edit + ['revision' => $session->revision])->assertUnprocessable();
        $this->deleteJson('/api/sessions/'.$id)->assertConflict();
        $this->assertNull($session->fresh()->notes);
    }

    public function test_long_saved_timer_can_be_edited_with_its_recorded_duration_and_assumptions(): void
    {
        $id = $this->postJson('/api/sessions/start', $this->entry())->assertCreated()->json('id');
        $this->travelTo(now()->addHour());
        $this->ecoWithRevision($id, ['eco_changes' => [['at' => now()->format('Y-m-d\TH:i:s'), 'enabled' => true]]])
            ->assertOk();
        $this->travelTo(now()->addDays(8)->subHour());
        $this->postJson('/api/sessions/'.$id.'/stop')->assertOk()->assertJsonPath('estimate.hours', 192);
        $original = CoolingSession::findOrFail($id);
        $edit = $this->entry([
            'started_at' => $original->started_at->format('Y-m-d\TH:i:s'),
            'ended_at' => $original->ended_at->format('Y-m-d\TH:i:s'),
            'eco_changes' => [[
                'at' => $original->eco_at->format('Y-m-d\TH:i:s'),
                'enabled' => true,
            ]],
            'notes' => 'Corrected the note after reviewing this timer.',
        ]);

        $this->postJson('/api/estimate', $edit)->assertUnprocessable()->assertJsonValidationErrors('ended_at');
        $this->postJson('/api/sessions', $edit)->assertUnprocessable()->assertJsonValidationErrors('ended_at');
        $preview = $this->review($edit, $original);
        $this->assertEqualsWithDelta($original->estimate['kwh'], $preview['kwh'], 0.000001);
        $this->assertEqualsWithDelta($original->estimate['cost'], $preview['cost'], 0.0001);
        $saved = $this->putJson('/api/sessions/'.$id, $edit + [
            'revision' => $original->revision,
            'preview_token' => $preview['preview_token'],
        ])->assertOk()->assertJsonPath('notes', $edit['notes']);
        $this->assertSame($original->estimate, $original->fresh()->estimate);
        $this->assertSame($original->assumptions, $original->fresh()->assumptions);
        $this->assertSame($original->eco_changes, $original->fresh()->eco_changes);

        $longer = array_replace($edit, ['started_at' => $original->started_at->subSecond()->format('Y-m-d\TH:i:s')]);
        $this->postJson('/api/estimate', $longer + ['session_id' => $id, 'revision' => $saved->json('revision')])
            ->assertUnprocessable()->assertJsonValidationErrors('ended_at');
        $this->putJson('/api/sessions/'.$id, $longer + ['revision' => $saved->json('revision')])
            ->assertUnprocessable()->assertJsonValidationErrors('ended_at');

        $shorter = array_replace($edit, ['ended_at' => $original->ended_at->subHour()->format('Y-m-d\TH:i:s')]);
        $this->updateWithPreview($id, $shorter)->assertOk()->assertJsonPath('estimate.hours', 191);
    }

    public function test_preview_token_rejects_tampering_changed_input_and_missing_review(): void
    {
        $data = $this->entry();
        $quote = $this->review($data);
        $this->postJson('/api/sessions', $data)->assertUnprocessable();
        $this->postJson('/api/sessions', $data + ['preview_token' => 'invalid-preview-token'])->assertUnprocessable();
        $changed = $this->entry(['temperature' => 25]);
        $this->postJson('/api/sessions', $changed + ['preview_token' => $quote['preview_token']])->assertUnprocessable();
        $this->assertDatabaseCount('cooling_sessions', 0);
    }

    public function test_revision_is_stable_after_saving_string_temperature_inputs(): void
    {
        $id = $this->createWithPreview($this->entry(['temperature' => '26']))->assertCreated()->json('id');
        $stored = CoolingSession::findOrFail($id);
        $data = $this->entry(['temperature' => '27', 'notes' => 'Temperature correction']);
        $quote = $this->review($data, $stored);
        $saved = $this->putJson('/api/sessions/'.$id, $data + [
            'revision' => $stored->revision,
            'preview_token' => $quote['preview_token'],
        ])->assertOk();

        $this->assertSame(CoolingSession::findOrFail($id)->revision, $saved->json('revision'));
        $this->deleteJson('/api/sessions/'.$id, ['revision' => $saved->json('revision')])->assertNoContent();
    }

    public function test_preview_is_bound_to_its_user_and_expires_after_twenty_minutes(): void
    {
        $data = $this->entry();
        $quote = $this->review($data);
        $this->actingAs($this->brother)->postJson('/api/sessions', $data + [
            'preview_token' => $quote['preview_token'],
        ])->assertForbidden();

        $this->travel(21)->minutes();
        $this->actingAs($this->owner)->postJson('/api/sessions', $data + [
            'preview_token' => $quote['preview_token'],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('cooling_sessions', 0);
    }

    public function test_preview_for_one_session_cannot_be_used_for_another_session(): void
    {
        $first = $this->createWithPreview($this->entry())->assertCreated()->json('id');
        $secondData = $this->entry(['started_at' => '2026-11-25T16:00:00', 'ended_at' => '2026-11-25T17:00:00']);
        $second = $this->createWithPreview($secondData)->assertCreated()->json('id');
        $firstSession = CoolingSession::findOrFail($first);
        $quote = $this->review($secondData, $firstSession);

        $this->putJson('/api/sessions/'.$second, $secondData + [
            'revision' => CoolingSession::findOrFail($second)->revision,
            'preview_token' => $quote['preview_token'],
        ])->assertUnprocessable();
        $this->assertNull(CoolingSession::findOrFail($second)->notes);
    }

    public function test_logging_a_temperature_change_preserves_legacy_power_assumptions(): void
    {
        $assumptions = CoolingSetting::current();
        unset($assumptions['temperature_percent_per_degree']);
        $data = $this->entry([
            'temperature' => 25,
            'started_at' => '2026-11-25T14:00:00',
            'ended_at' => '2026-11-25T16:00:00',
        ]);
        $legacy = CoolingSession::create($data + [
            'assumptions' => $assumptions,
            'estimate' => app(EnergyEstimator::class)->calculate($data, $assumptions),
        ]);
        $changed = array_replace($data, ['temperature_changes' => [['at' => '2026-11-25T15:00:00', 'temperature' => 27]]]);
        $quote = $this->review($changed, $legacy);
        $this->assertEqualsWithDelta(1.46, $quote['kwh'], 0.000001);
        $this->assertEqualsWithDelta(0.79, $quote['temperature_breakdown'][0]['kwh'], 0.000001);

        $saved = $this->putJson('/api/sessions/'.$legacy->id, $changed + [
            'revision' => $legacy->revision,
            'preview_token' => $quote['preview_token'],
        ])->assertOk();
        $this->assertEqualsWithDelta($legacy->estimate['kwh'], $saved->json('estimate.kwh'), 0.000001);
        $this->assertEquals(0, $saved->json('assumptions.temperature_percent_per_degree') ?? 0);
    }

    public function test_live_eco_on_off_on_and_corrections_preserve_the_timeline(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $this->putCoolingSettings(array_replace(CoolingSetting::current(), [
            'normal_watts' => 670, 'eco_watts' => 500, 'cooldown_minutes' => 0,
            'temperature_percent_per_degree' => 0,
        ]))->assertOk();
        $id = $this->postJson('/api/sessions/start', ['temperature' => 26, 'room_heat' => 'warm', 'fan' => 'low'])
            ->assertCreated()->json('id');
        $this->travel(4)->hours();
        $before = CoolingSession::findOrFail($id);
        $events = [
            ['at' => '2026-11-25T13:00:00', 'enabled' => true],
            ['at' => '2026-11-25T14:00:00', 'enabled' => false],
            ['at' => '2026-11-25T15:00:00', 'enabled' => true],
        ];
        $this->putJson('/api/sessions/'.$id.'/eco', [
            'revision' => $before->revision, 'eco_changes' => $events,
        ])->assertOk()->assertJsonCount(3, 'eco_changes');
        $state = $this->getJson('/api/state')->assertOk();
        $this->assertEqualsWithDelta(2.34, $state->json('active.live_estimate.kwh'), 0.000001);
        $this->assertEquals(120, $state->json('active.live_estimate.eco_minutes'));

        $this->putJson('/api/sessions/'.$id.'/eco', ['revision' => $before->revision, 'eco_changes' => []])->assertConflict();
        $current = CoolingSession::findOrFail($id);
        $this->putJson('/api/sessions/'.$id.'/eco', ['revision' => $current->revision, 'eco_changes' => []])
            ->assertOk()->assertJsonPath('eco_changes', []);
        $this->assertEqualsWithDelta(2.68, $this->getJson('/api/state')->json('active.live_estimate.kwh'), 0.000001);

        $this->putJson('/api/sessions/'.$id.'/eco', ['revision' => CoolingSession::findOrFail($id)->revision, 'eco_changes' => $events])->assertOk();
        $stopped = $this->postJson('/api/sessions/'.$id.'/stop', ['ended_at' => '2026-11-25T14:30:00'])
            ->assertOk()->assertJsonCount(2, 'eco_changes');
        $this->assertEqualsWithDelta(1.505, $stopped->json('estimate.kwh'), 0.000001);
        $this->assertEquals(60, $stopped->json('estimate.eco_minutes'));
    }
}
