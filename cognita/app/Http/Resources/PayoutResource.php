<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\PayoutStatus;
use App\Models\Payout;
use App\Support\HumanTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Formats one payout withdrawal for display in an instructor payouts list.
 */
class PayoutResource extends JsonResource
{
    /**
     * Formats the payout for display in an instructor payouts list. No
     * database records are written.
     *
     * @param  Request  $request  Current request.
     * @return array<string, mixed> Payout fields: id, amount_cents, currency, status, status_label, reference, created_at, and paid_at.
     */
    public function toArray(Request $request): array
    {
        /** @var Payout $payout */
        $payout = $this->resource;

        return [
            'id' => (int) $payout->getKey(),
            'amount_cents' => (int) $payout->amount_cents,
            'currency' => (string) $payout->currency,
            'status' => $payout->status->value,
            'status_label' => $this->label($payout->status),
            'reference' => (string) ($payout->reference ?? ''),
            'created_at' => HumanTime::ago($payout->created_at),
            'paid_at' => $payout->paid_at?->toIso8601String(),
        ];
    }

    private function label(PayoutStatus $status): string
    {
        return match ($status) {
            PayoutStatus::Paid => 'Sent',
            PayoutStatus::InTransit => 'In transit',
            PayoutStatus::Failed => 'Failed',
            default => 'Pending',
        };
    }
}
