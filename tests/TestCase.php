<?php

namespace Tests;

use App\Models\CoolingSession;
use App\Models\CoolingSetting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function putCoolingSettings(array $changes, ?array $original = null, string $path = '/api/settings'): TestResponse
    {
        return $this->putJson($path, $changes + [
            'original' => array_intersect_key($original ?? CoolingSetting::current(), $changes),
        ]);
    }

    protected function createWithPreview(array $data): TestResponse
    {
        $preview = $this->postJson('/api/estimate', $data);
        if (! $preview->isSuccessful()) {
            return $preview;
        }

        return $this->postJson('/api/sessions', $data + [
            'preview_token' => $preview->json('preview_token'),
        ]);
    }

    protected function updateWithPreview(int $id, array $data): TestResponse
    {
        $revision = CoolingSession::findOrFail($id)->revision;
        $preview = $this->postJson('/api/estimate', $data + [
            'session_id' => $id,
            'revision' => $revision,
        ]);
        if (! $preview->isSuccessful()) {
            return $preview;
        }

        return $this->putJson('/api/sessions/'.$id, $data + [
            'revision' => $revision,
            'preview_token' => $preview->json('preview_token'),
        ]);
    }

    protected function removeWithRevision(int $id): TestResponse
    {
        return $this->deleteJson('/api/sessions/'.$id, [
            'revision' => CoolingSession::findOrFail($id)->revision,
        ]);
    }

    protected function ecoWithRevision(int $id, array $data): TestResponse
    {
        return $this->putJson('/api/sessions/'.$id.'/eco', $data + [
            'revision' => CoolingSession::findOrFail($id)->revision,
        ]);
    }
}
