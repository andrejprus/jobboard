<?php

namespace App\Http\Resources\Moderation;

use App\Models\Moderation\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Report */
final class ReportReceiptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'status' => $this->status->value ?? 'open'];
    }
}
