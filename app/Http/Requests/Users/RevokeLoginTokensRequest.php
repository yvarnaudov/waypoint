<?php

namespace App\Http\Requests\Users;

class RevokeLoginTokensRequest extends IssueLoginTokenRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }
}
