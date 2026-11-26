<?php

namespace App\Http\Controllers;

use App\Http\Resources\RegistrationResource;
use App\Models\EventRegistration;
use App\Support\RegistrationRules;
use Illuminate\Http\Request;

class MyRegistrationsController extends Controller
{
    public function index(Request $request)
    {
        $mine = EventRegistration::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('status', RegistrationRules::ACTIVE)
            ->with('event')
            ->get()
            ->sortBy(fn ($r) => $r->event->starts_at)
            ->values();

        return RegistrationResource::collection($mine);
    }
}
