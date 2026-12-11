<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\IssueLoginTokenRequest;
use App\Http\Requests\Users\RevokeLoginTokensRequest;
use App\Models\LoginToken;
use App\Models\User;
use App\Services\QrCodeRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Organizer tools to give a kid a QR login card, or take it away. */
class LoginTokenController extends Controller
{
    public function store(IssueLoginTokenRequest $request, User $user, QrCodeRenderer $qr): JsonResponse
    {
        [$token, $plain] = LoginToken::issue($user, printed: $request->boolean('printed'));

        $url = route('qr-login.show', ['token' => $plain]);

        return response()->json([
            'url' => $url,
            'qr' => $qr->dataUri($url),
            'single_use' => $token->single_use,
            'expires_at' => $token->expires_at->toIso8601String(),
        ], 201);
    }

    public function destroy(RevokeLoginTokensRequest $request, User $user): Response
    {
        $user->loginTokens()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        return response()->noContent();
    }
}
