<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\IssueLoginCardsRequest;
use App\Models\LoginToken;
use App\Models\User;
use App\Services\QrCodeRenderer;
use Illuminate\Http\JsonResponse;

class LoginCardController extends Controller
{
    /** Issues a reusable, revocable (90 day) QR login for each user and returns what to print. */
    public function store(IssueLoginCardsRequest $request, QrCodeRenderer $qr): JsonResponse
    {
        $cards = User::whereIn('id', $request->validated('user_ids'))->orderBy('name')->get()->map(function (User $user) use ($qr) {
            [, $plain] = LoginToken::issue($user, printed: true);

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'qr' => $qr->dataUri(route('qr-login.show', ['locale' => config('app.locale'), 'token' => $plain])),
            ];
        });

        return response()->json(['cards' => $cards->values()], 201);
    }
}
