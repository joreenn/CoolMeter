<?php

namespace App\Services;

use App\Models\CoolingSession;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class SessionPreview
{
    public function requireRevision(Request $request, CoolingSession $session): void
    {
        $revision = $request->input('revision');
        abort_unless(is_string($revision) && hash_equals($session->revision, $revision), 409,
            'This session has changed. Review its latest version before saving.');
    }

    public function issue(Request $request, array $input, array $assumptions, ?CoolingSession $session): string
    {
        return Crypt::encryptString(json_encode([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'session_id' => $session?->id,
            'revision' => $session?->revision,
            'expires_at' => now()->addMinutes(20)->timestamp,
            'input_hash' => $this->inputHash($input),
            'assumptions' => $assumptions,
        ], JSON_THROW_ON_ERROR));
    }

    public function assumptions(Request $request, array $input, ?CoolingSession $session = null): array
    {
        $token = $request->input('preview_token');
        if (!is_string($token) || strlen($token) > 32768) {
            $this->reviewAgain();
        }
        try {
            $preview = json_decode(Crypt::decryptString($token), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            $this->reviewAgain();
        }
        abort_unless(($preview['user_id'] ?? null) === $request->user()?->getAuthIdentifier(), 403,
            'Review this estimate using your own account.');
        if (($preview['session_id'] ?? null) !== $session?->id
            || !is_int($preview['expires_at'] ?? null) || $preview['expires_at'] <= now()->timestamp
            || !hash_equals((string) ($preview['input_hash'] ?? ''), $this->inputHash($input))
            || !is_array($preview['assumptions'] ?? null)) {
            $this->reviewAgain();
        }
        if ($session) {
            $this->requireRevision($request, $session);
            abort_unless(($preview['revision'] ?? null) === $session->revision, 409,
                'This session has changed. Review its latest version before saving.');
        }

        return $preview['assumptions'];
    }

    private function inputHash(array $input): string
    {
        $canonical = [
            'temperature' => (int) $input['temperature'],
            'fan' => $input['fan'],
            'room_heat' => $input['room_heat'],
            'notes' => $input['notes'] ?? null,
            'temperature_changes' => $input['temperature_changes'] ?? [],
            'eco_changes' => $input['eco_changes'] ?? null,
        ];
        foreach (['started_at', 'ended_at', 'eco_at'] as $field) {
            $canonical[$field] = empty($input[$field])
                ? null
                : CarbonImmutable::parse($input[$field], 'Asia/Manila')->toIso8601String();
        }

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    private function reviewAgain(): never
    {
        throw ValidationException::withMessages([
            'preview_token' => 'Review the estimate again before saving. A preview is valid for 20 minutes and only for the details you reviewed.',
        ]);
    }
}
