<?php

namespace App\Services\Games;

/** The games, in the order the খেলাঘর lists them. */
final class GameRegistry
{
    public const GAMES = [
        DailyFiveGame::KEY => DailyFiveGame::class,
        AyahGame::KEY => AyahGame::class,
    ];

    public function has(string $key): bool
    {
        return array_key_exists($key, self::GAMES);
    }

    public function get(string $key): GameType
    {
        abort_unless($this->has($key), 404);

        return app(self::GAMES[$key]);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys(self::GAMES);
    }
}
