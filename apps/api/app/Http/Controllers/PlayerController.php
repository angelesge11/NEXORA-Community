<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProfileResource;
use App\Models\PlayerProfile;
use Illuminate\Http\Request;

class PlayerController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $profiles = PlayerProfile::query()
            ->with('user.gameAccounts')
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(username) like ?', [$like])
                    ->orWhereRaw('lower(display_name) like ?', [$like]));
            })
            ->orderBy('display_name')
            ->paginate(24)
            ->withQueryString();

        return ProfileResource::collection($profiles);
    }

    public function show(PlayerProfile $profile): ProfileResource
    {
        return new ProfileResource($profile->load('user.gameAccounts'));
    }
}
