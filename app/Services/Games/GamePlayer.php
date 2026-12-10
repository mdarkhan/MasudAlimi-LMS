<?php

namespace App\Services\Games;

use Illuminate\Http\Request;

/**
 * Who is playing: a signed-in user, or an anonymous browser (random 40-hex token in the `game_guest` cookie — no
 * name, IP or anything else is kept for guests). `none()` = a guest who has not played yet.
 */
final class GamePlayer
{
    public const COOKIE = 'game_guest';

    private function __construct(public readonly ?int $userId, public readonly ?string $guestToken) {}

    public static function fromRequest(Request $request): self
    {
        if ($request->user()) {
            return new self((int) $request->user()->getKey(), null);
        }
        $token = $request->cookie(self::COOKIE);

        return new self(null, is_string($token) && preg_match('/^[a-f0-9]{40}$/', $token) ? $token : null);
    }

    public static function newGuest(): self
    {
        return new self(null, bin2hex(random_bytes(20)));
    }

    public function isGuest(): bool
    {
        return $this->userId === null;
    }

    public function known(): bool
    {
        return $this->userId !== null || $this->guestToken !== null;
    }

    /** @return array{user_id: ?int, guest_token: ?string} */
    public function key(): array
    {
        return ['user_id' => $this->userId, 'guest_token' => $this->userId ? null : $this->guestToken];
    }
}
