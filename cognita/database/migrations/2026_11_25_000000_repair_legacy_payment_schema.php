<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'payment_transactions' => ['provider'],
            'users' => ['momo_phone'],
            'moderation_flags' => ['signals', 'provider_risk', 'provider_labels'],
            'payouts' => ['provider', 'destination', 'fee_cents', 'net_cents', 'merchant_reference', 'failure_reason'],
        ] as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $legacy = array_values(array_filter(
                $columns,
                static fn (string $column): bool => Schema::hasColumn($table, $column),
            ));

            if ($legacy !== []) {
                Schema::table($table, static function (Blueprint $blueprint) use ($legacy): void {
                    $blueprint->dropColumn($legacy);
                });
            }
        }
    }

    public function down(): void {}
};
