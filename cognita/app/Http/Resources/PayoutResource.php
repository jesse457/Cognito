<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Payout;
use App\Support\HumanTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One withdrawal from an instructor's platform balance. */
class PayoutResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Payout $payout */
        $payout = $this->resource;

        return [
            'id' => (int) $payout->getKey(),
            'amount_cents' => (int) $payout->amount_cents,
            'currency' => (string) $payout->currency,
            'status' => (string) $payout->status,
            'status_label' => $this->label((string) $payout->status),
            'reference' => (string) ($payout->reference ?? ''),
            'created_at' => HumanTime::ago($payout->created_at),
            'paid_at' => $payout->paid_at?->toIso8601String(),
        ];
    }

    private function label(string $status): string
    {
        return match ($status) {
            Payout::STATUS_PAID => 'Sent',
            Payout::STATUS_IN_TRANSIT => 'In transit',
            Payout::STATUS_FAILED => 'Failed',
            default => 'Pending',
        };
    }
}
