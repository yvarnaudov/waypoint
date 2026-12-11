<?php

namespace App\Http\Controllers\Competitions;

use App\Actions\RegisterScan;
use App\Actions\RevealHint;
use App\Actions\RevealLocation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scans\RevealLocationRequest;
use App\Http\Requests\Scans\ScanPreviewRequest;
use App\Http\Requests\Scans\ScanRequest;
use App\Models\Checkpoint;
use App\Support\DeviceCookie;
use App\Support\Position;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class ScanController extends Controller
{
    /** What the runner sees after scanning, before confirming. Only registered runners may look. */
    public function preview(ScanPreviewRequest $request): JsonResponse
    {
        $checkpoint = Checkpoint::where('qr_token', $request->validated('token'))->with('competition')->firstOrFail();

        abort_unless(
            $checkpoint->competition->competitors()->whereKey($request->user()->getKey())->exists(),
            403,
        );

        return response()->json([
            'competition' => $checkpoint->competition->name,
            'checkpoint' => $checkpoint->name,
            // So the phone knows to fetch its location before confirming.
            'geofence_meters' => $checkpoint->competition->geofence_meters,
        ]);
    }

    public function store(ScanRequest $request, RegisterScan $registerScan): JsonResponse
    {
        $checkpoint = Checkpoint::where('qr_token', $request->validated('token'))->with('competition')->firstOrFail();

        $scan = $registerScan(
            $request->user(),
            $checkpoint,
            $request->cookie('device'),
            $request->validated('scanned_at') ? Carbon::parse($request->validated('scanned_at')) : null,
            $request->validated('client_id'),
            $request->filled('lat') ? new Position((float) $request->validated('lat'), (float) $request->validated('lon'), $request->filled('accuracy') ? (float) $request->validated('accuracy') : null) : null,
        );

        $run = $scan->run()->first();

        $response = response()->json([
            'message' => __('Registered successfully'),
            'points_awarded' => $scan->points_awarded,
            'finished' => $run->isFinished(),
            'checkpoint' => ['order' => $checkpoint->order, 'name' => $checkpoint->name],
            // True when this was an upload of a scan we already had: nothing new was recorded.
            'duplicate' => ! $scan->wasRecentlyCreated,
        ], $scan->wasRecentlyCreated ? 201 : 200);

        // A run that was just bound to this phone (first scan after a switch of browser, or an organizer's reset)
        // needs the cookie, or the next scan would look like a different device. Only for a scan recorded now: a
        // re-sent duplicate must never hand another phone this run's token.
        return ! $scan->wasRecentlyCreated || $request->cookie(DeviceCookie::NAME) === $run->device_token
            ? $response
            : $response->withCookie(DeviceCookie::make($run->device_token));
    }

    public function reveal(RevealLocationRequest $request, Checkpoint $checkpoint, RevealLocation $reveal): JsonResponse
    {
        $reveal($request->user(), $checkpoint);

        return response()->json(['lat' => $checkpoint->lat, 'lon' => $checkpoint->lon]);
    }

    public function revealHint(RevealLocationRequest $request, Checkpoint $checkpoint, RevealHint $reveal): JsonResponse
    {
        $reveal($request->user(), $checkpoint);

        return response()->json(['hint' => $checkpoint->hint]);
    }
}
