<?php

namespace App\Http\Controllers;

use App\Models\GamePuzzle;
use App\Services\Games\GamePlayer;
use App\Services\Games\GameRegistry;
use App\Services\Games\GameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

/**
 * খেলাঘর (owner 2026-12-11): the hub and each game's screen. Open to everyone; a game that needs an identity
 * (দৈনিক ৫ প্রশ্ন) asks guests to sign in. Students see it inside their own panel, everyone else in the public layout.
 */
class GameController extends Controller
{
    public function __construct(private readonly GameService $service, private readonly GameRegistry $games) {}

    public function index(Request $request): View
    {
        $player = GamePlayer::fromRequest($request);

        return view('games.index', [
            'hub' => $this->service->hub($player),
            'streak' => $this->service->streak($player),
        ]);
    }

    public function show(Request $request, string $game): View
    {
        $type = $this->games->get($game);
        $player = GamePlayer::fromRequest($request);
        $puzzle = $this->service->puzzle($game);
        $play = $puzzle ? $this->service->playOf($puzzle, $player) : null;
        $locked = $player->isGuest() && ! $type->guestsMayPlay();

        return view('games.show', [
            'game' => $game,
            'locked' => $locked,
            'puzzle' => $puzzle,
            'number' => $puzzle ? $this->service->number($puzzle) : null,
            // Nothing of the puzzle is sent to someone who may not play it.
            'rounds' => $puzzle && ! $locked ? $type->present($puzzle) : [],
            'answers' => $play?->answers ?? [],
            'streak' => $this->service->streak($player),
        ]);
    }

    public function answer(Request $request, string $game): JsonResponse
    {
        $this->games->get($game);
        $data = $request->validate([
            'puzzle' => ['required', 'integer'],
            'round' => ['required', 'integer', 'min:0', 'max:50'],
            'given' => ['present'],
        ]);
        $puzzle = $this->service->puzzle($game);
        if (! $puzzle instanceof GamePuzzle || $puzzle->id !== (int) $data['puzzle']) {
            return response()->json(['message' => __('games.stale'), 'stale' => true], 409);
        }

        $player = GamePlayer::fromRequest($request);
        $newGuest = $player->isGuest() && ! $player->known();
        if ($newGuest) {
            $player = GamePlayer::newGuest();
        }
        $result = $this->service->answer($puzzle, $player, (int) $data['round'], $data['given']);
        if ($result['finished']) {
            $result['streak'] = $this->service->streak($player);
        }

        $response = response()->json($result);
        if ($newGuest) {
            $response->withCookie(Cookie::make(GamePlayer::COOKIE, $player->guestToken, 60 * 24 * 730));
        }

        return $response;
    }
}
