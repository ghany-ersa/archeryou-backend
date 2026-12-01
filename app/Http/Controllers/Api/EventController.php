<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public const MAX_EVENTS = 50;

    /** Stores a batch of client events; the app sends them after each outbox flush. */
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'events' => ['required', 'array', 'max:'.self::MAX_EVENTS],
            'events.*.name' => ['required', 'string', Rule::in(AppEvent::NAMES)],
            'events.*.occurred_at' => ['required', 'date'],
            'events.*.properties' => ['nullable', 'array', 'max:10'],
        ]);

        $user = $request->user();
        $athleteId = $user->athlete?->id;
        $now = now();

        AppEvent::insert(array_map(fn (array $e) => [
            'user_id' => $user->id,
            'athlete_id' => $athleteId,
            'name' => $e['name'],
            'properties' => isset($e['properties']) ? json_encode($e['properties']) : null,
            'occurred_at' => Carbon::parse($e['occurred_at'])->utc(),
            'created_at' => $now,
        ], $data['events']));

        return response()->json(['accepted' => count($data['events'])], 202);
    }
}
