<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Requests\UpsertGameAccountRequest;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request->user()));
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->playerProfile->update($request->validated());

        return response()->json($this->payload($user));
    }

    public function upsertGameAccount(UpsertGameAccountRequest $request, string $game): JsonResponse
    {
        abort_unless(array_key_exists($game, config('nexora.games')), 404);

        $user = $request->user();
        $user->gameAccounts()->updateOrCreate(['game' => $game], $request->validated());

        return response()->json($this->payload($user));
    }

    public function deleteGameAccount(Request $request, string $game): JsonResponse
    {
        abort_unless(array_key_exists($game, config('nexora.games')), 404);

        $user = $request->user();
        $user->gameAccounts()->where('game', $game)->delete();

        return response()->json($this->payload($user));
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    private function payload(User $user): array
    {
        $user->load('playerProfile', 'gameAccounts');

        return [
            'id' => $user->id,
            'role' => $user->role,
            'discord_username' => $user->discord_username,
            'profile' => (new ProfileResource($user->playerProfile->setRelation('user', $user)))->resolve(),
        ];
    }
}
