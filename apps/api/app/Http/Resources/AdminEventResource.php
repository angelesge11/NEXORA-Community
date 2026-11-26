<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AdminEventResource extends EventResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'pending_count' => (int) ($this->pending_count ?? 0), 'created_at' => $this->created_at->toIso8601String()]
            + $this->base();
    }
}
