<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Special fonts and the page without the signature ("design"), and more
 * than one co-host ("co_hosts"), become premium features. Events that
 * already have the plan — those with the full gift list — get them too,
 * from the same source, purchase and end, so nobody is charged again.
 */
return new class extends Migration
{
    private const FEATURES = ['design', 'co_hosts'];

    public function up(): void
    {
        DB::table('feature_grants')
            ->where('feature', 'full_gift_list')
            ->get()
            ->each(function (object $grant): void {
                foreach (self::FEATURES as $feature) {
                    $exists = DB::table('feature_grants')
                        ->where('grantable_type', $grant->grantable_type)
                        ->where('grantable_id', $grant->grantable_id)
                        ->where('feature', $feature)
                        ->exists();

                    if (! $exists) {
                        DB::table('feature_grants')->insert([
                            'grantable_type' => $grant->grantable_type,
                            'grantable_id' => $grant->grantable_id,
                            'feature' => $feature,
                            'source' => $grant->source,
                            'premium_purchase_id' => $grant->premium_purchase_id,
                            'expires_at' => $grant->expires_at,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        DB::table('feature_grants')->whereIn('feature', self::FEATURES)->delete();
    }
};
