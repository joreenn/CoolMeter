<?php

namespace Tests\Feature;

use App\Models\CoolingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const DETAILS = ['temperature' => 26, 'room_heat' => 'warm', 'fan' => 'low'];
    private const TIMES = ['started_at' => '2026-12-17T08:00', 'ended_at' => '2026-12-17T09:00'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-17 18:00:00', 'Asia/Manila'));
    }

    private function exportedRows(): array
    {
        $csv = $this->get('/api/export')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $headings = fgetcsv($stream, escape: '');
        $rows = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            $rows[] = array_combine($headings, $row);
        }
        fclose($stream);

        return $rows;
    }

    public function test_restore_returns_original_session_to_history_totals_and_csv(): void
    {
        $note = "Curtains closed, fan on \"low\"\nChanged temperature after Eco.";
        $id = $this->createWithPreview(self::DETAILS + self::TIMES + [
            'notes' => $note,
            'temperature_changes' => [['at' => '2026-12-17T08:40', 'temperature' => 27]],
            'eco_changes' => [['at' => '2026-12-17T08:20', 'enabled' => true]],
        ])->assertCreated()->json('id');
        $original = CoolingSession::findOrFail($id);
        $summary = $this->getJson('/api/state')->assertOk()->assertJsonPath('sessions_count', 1)->json('summary_key');

        $this->removeWithRevision($id)->assertNoContent();
        $this->assertSoftDeleted($original);
        $deletedSummary = $this->getJson('/api/state?summary='.rawurlencode($summary))->assertOk()
            ->assertJsonPath('sessions_count', 0)->assertJsonPath('month.cost', 0)
            ->assertJsonPath('month.kwh', 0)->json('summary_key');
        $this->getJson('/api/sessions?month=2026-12')->assertOk()
            ->assertJsonPath('total', 0)->assertJsonCount(0, 'sessions');
        $this->getJson('/api/sessions/'.$id)->assertNotFound();
        $this->assertSame([], $this->exportedRows());

        $deleted = $this->getJson('/api/sessions/deleted')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('sessions.0.id', $id)->assertJsonCount(1, 'sessions')->json('sessions.0');
        $this->assertNotEmpty($deleted['deleted_at']);
        $this->putCoolingSettings(['normal_watts' => 900])->assertOk();
        $this->postJson('/api/sessions/'.$id.'/restore', ['revision' => $deleted['revision']])->assertNoContent();

        $this->assertNotSoftDeleted($original);
        $restored = CoolingSession::findOrFail($id);
        $this->assertSame($original->estimate, $restored->estimate);
        $this->assertSame($original->assumptions, $restored->assumptions);
        $this->assertSame($original->temperature_changes, $restored->temperature_changes);
        $this->assertSame($original->eco_changes, $restored->eco_changes);
        $this->assertSame($note, $restored->notes);
        $this->getJson('/api/sessions/deleted')->assertOk()->assertJsonCount(0, 'sessions');
        $this->getJson('/api/sessions/'.$id)->assertOk()->assertJsonPath('notes', $note);
        $this->getJson('/api/sessions?month=2026-12')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('sessions.0.id', $id);
        $restoredState = $this->getJson('/api/state?summary='.rawurlencode($deletedSummary))->assertOk()
            ->assertJsonPath('sessions_count', 1)->assertJsonPath('sessions.0.id', $id);
        $this->assertEqualsWithDelta($original->estimate['cost'], $restoredState->json('month.cost'), 0.0001);
        $this->assertEqualsWithDelta($original->estimate['kwh'], $restoredState->json('month.kwh'), 0.000001);
        $this->assertSame($note, $this->exportedRows()[0]['Notes']);
    }

    public function test_restore_rejects_overlap_and_allows_adjacent_sessions(): void
    {
        $id = $this->createWithPreview(self::DETAILS + self::TIMES)->assertCreated()->json('id');
        $this->removeWithRevision($id)->assertNoContent();
        $revision = $this->getJson('/api/sessions/deleted')->json('sessions.0.revision');

        $replacement = $this->createWithPreview(self::DETAILS + self::TIMES)->assertCreated()->json('id');
        $this->postJson('/api/sessions/'.$id.'/restore', ['revision' => $revision])
            ->assertUnprocessable()->assertJsonValidationErrors('started_at');
        $this->assertSoftDeleted('cooling_sessions', ['id' => $id]);
        $this->assertNotSoftDeleted('cooling_sessions', ['id' => $replacement]);
        $this->getJson('/api/sessions/deleted')->assertJsonPath('sessions.0.revision', $revision);

        $adjacent = $this->createWithPreview(self::DETAILS + [
            'started_at' => '2026-12-17T09:00', 'ended_at' => '2026-12-17T10:00',
        ])->assertCreated()->json('id');
        $this->removeWithRevision($replacement)->assertNoContent();
        $this->postJson('/api/sessions/'.$id.'/restore', ['revision' => $revision])->assertNoContent();
        $this->assertNotSoftDeleted('cooling_sessions', ['id' => $id]);
        $this->assertNotSoftDeleted('cooling_sessions', ['id' => $adjacent]);
    }

    public function test_repeated_delete_and_restore_reject_stale_revisions_in_the_same_second(): void
    {
        $session = $this->createWithPreview(self::DETAILS + self::TIMES)->assertCreated()->json();
        $path = '/api/sessions/'.$session['id'];
        $this->deleteJson($path, ['revision' => $session['revision']])->assertNoContent();
        $oldTrashRevision = $this->getJson('/api/sessions/deleted')->json('sessions.0.revision');
        $this->postJson($path.'/restore', ['revision' => $oldTrashRevision])->assertNoContent();
        $this->postJson($path.'/restore', ['revision' => $oldTrashRevision])->assertConflict();
        $this->deleteJson($path, ['revision' => $session['revision']])->assertConflict();

        $this->removeWithRevision($session['id'])->assertNoContent();
        $this->postJson($path.'/restore', ['revision' => $oldTrashRevision])->assertConflict();
        $currentTrashRevision = $this->getJson('/api/sessions/deleted')->json('sessions.0.revision');
        $this->assertNotSame($oldTrashRevision, $currentTrashRevision);
        $this->postJson($path.'/restore', ['revision' => $currentTrashRevision])->assertNoContent();
    }

    public function test_discarded_timer_frees_the_active_slot_and_does_not_appear_in_trash(): void
    {
        $id = $this->postJson('/api/sessions/start', self::DETAILS)->assertCreated()->json('id');
        $this->postJson('/api/sessions/'.$id.'/restore', [])->assertNotFound();
        $this->removeWithRevision($id)->assertNoContent();
        $this->assertDatabaseMissing('cooling_sessions', ['id' => $id]);
        $this->getJson('/api/sessions/deleted')->assertOk()->assertJsonCount(0, 'sessions');
        $this->postJson('/api/sessions/start', self::DETAILS)->assertCreated();
    }

    public function test_trash_requires_sign_in_and_members_can_restore_a_shared_session(): void
    {
        config(['journal.require_login' => true]);
        $this->getJson('/api/sessions/deleted')->assertUnauthorized();
        $this->postJson('/api/sessions/1/restore', [])->assertUnauthorized();

        $owner = User::factory()->create(['id' => 1]);
        $this->actingAs($owner);
        $id = $this->createWithPreview(self::DETAILS + self::TIMES)->assertCreated()->json('id');
        $this->removeWithRevision($id)->assertNoContent();

        $member = User::factory()->create();
        $this->actingAs($member);
        $revision = $this->getJson('/api/sessions/deleted')->assertOk()
            ->assertJsonPath('sessions.0.id', $id)->json('sessions.0.revision');
        $this->postJson('/api/sessions/'.$id.'/restore', ['revision' => $revision])->assertNoContent();
        $this->actingAs($owner)->getJson('/api/sessions/'.$id)->assertOk()->assertJsonPath('id', $id);
    }

    public function test_trash_is_paginated_and_clamps_the_page_after_restoring_its_last_item(): void
    {
        $ids = [];
        for ($index = 0; $index < 21; $index++) {
            $id = $this->createWithPreview(self::DETAILS + self::TIMES)->assertCreated()->json('id');
            $this->removeWithRevision($id)->assertNoContent();
            $ids[] = $id;
        }
        $this->getJson('/api/sessions/deleted')->assertOk()->assertJsonPath('pages', 2)->assertJsonCount(20, 'sessions');
        $last = $this->getJson('/api/sessions/deleted?page=2')->assertOk()->assertJsonPath('page', 2)
            ->assertJsonCount(1, 'sessions')->assertJsonPath('sessions.0.id', $ids[0])->json('sessions.0');
        $this->postJson('/api/sessions/'.$ids[0].'/restore', ['revision' => $last['revision']])->assertNoContent();
        $this->getJson('/api/sessions/deleted?page=2')->assertOk()->assertJsonPath('page', 1)
            ->assertJsonPath('pages', 1)->assertJsonCount(20, 'sessions');
    }

    public function test_csv_treats_formula_like_notes_as_text(): void
    {
        $note = '= Evening note, fan "low"';
        $this->createWithPreview(self::DETAILS + self::TIMES + ['notes' => $note])->assertCreated();
        $this->assertSame("'".$note, $this->exportedRows()[0]['Notes']);
    }
}
