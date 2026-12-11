<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\HumanTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Formats one card payment transaction for display in an instructor sales
 * list.
 */
class PaymentTransactionResource extends JsonResource
{
    /**
     * Formats the transaction for display in an instructor sales list. No
     * database records are written.
     *
     * @param  Request  $request  Current request.
     * @return array<string, mixed> Transaction fields: id, reference, status, status_label, amount_cents, fee_cents, net_cents, currency, student, course, and created_at.
     */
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
            'course' => $this->course?->title,
            'created_at' => HumanTime::ago($this->created_at),
        ];
    }
}
