<?php

namespace App\Services;

use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Document numbers like SO-000001, counted per company. The row lock guarantees two users saving at
 * the same moment can never receive the same number.
 */
class Numbering
{
    public static function next(string $prefix): string
    {
        return DB::transaction(function () use ($prefix) {
            $key = ['company_id' => Tenant::id(), 'name' => $prefix];
            // insertOrIgnore first, so two first-ever requests cannot collide.
            DB::table('sequences')->insertOrIgnore($key + ['next_number' => 1]);
            $number = (int) DB::table('sequences')->where($key)->lockForUpdate()->value('next_number');
            DB::table('sequences')->where($key)->update(['next_number' => $number + 1]);

            return sprintf('%s-%06d', $prefix, $number);
        });
    }
}
