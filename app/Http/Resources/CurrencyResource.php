<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CurrencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'symbol' => $this->symbol,
            // Built-in currencies are shared and read-only; one a company added can be changed by that company.
            'is_system' => $this->company_id === null,
            'can_manage' => $this->company_id !== null && $this->company_id === $request->user('sanctum')?->company_id,
        ];
    }
}
