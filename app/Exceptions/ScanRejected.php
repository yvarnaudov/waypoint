<?php

namespace App\Exceptions;

use App\Enums\ScanFailure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ScanRejected extends RuntimeException
{
    /** @param array<string, mixed> $context extra facts about the refusal (shown in the message, and sent to JSON clients) */
    public function __construct(public readonly ScanFailure $failure, public readonly array $context = [])
    {
        parent::__construct($failure->message($context));
    }

    /** JSON clients get a stable `code`; page requests are sent back with an error. */
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'code' => $this->failure->value, ...$this->context], 422);
        }

        return back()->withErrors(['race' => $this->getMessage()]);
    }
}
