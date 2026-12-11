<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\QrSheetRequest;
use App\Models\Competition;
use App\Services\QrCodeRenderer;
use Illuminate\Http\JsonResponse;

class QrSheetController extends Controller
{
    /** Printable cards, one per checkpoint, each with the QR that runners scan. Shown in a modal, so this is JSON, not a page. */
    public function show(QrSheetRequest $request, Competition $competition, QrCodeRenderer $qr): JsonResponse
    {
        return response()->json([
            'competition' => ['id' => $competition->id, 'name' => $competition->name],
            'cards' => $competition->checkpoints()->get()->map(fn ($checkpoint) => [
                'id' => $checkpoint->id,
                'order' => $checkpoint->order,
                'name' => $checkpoint->name,
                // Always the default locale so every printed code points at the same pages.
                'qr' => $qr->dataUri(route('scan.landing', ['locale' => config('app.locale'), 'token' => $checkpoint->qr_token])),
            ])->values(),
        ]);
    }
}
