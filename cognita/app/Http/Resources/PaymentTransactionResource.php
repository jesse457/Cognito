<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\HumanTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One card payment in an instructor's sales list. */
class PaymentTransactionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->getKey(),
            'reference' => $this->reference,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'amount_cents' => (int) $this->amount_cents,
            'fee_cents' => (int) $this->fee_cents,
            'net_cents' => (int) $this->net_cents,
            'currency' => $this->currency,
            'student' => $this->student?->name ?? 'Former member',
            'classroom' => $this->classroom?->name,
            'created_at' => HumanTime::ago($this->created_at),
        ];
    }
}
