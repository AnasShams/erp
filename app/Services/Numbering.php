<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Document numbers like SO-000001. The row lock guarantees two users saving at
 * the same moment can never receive the same number.
 */
class Numbering
{
    public static function next(string $prefix): string
    {
        return DB::transaction(function () use ($prefix) {
            $row = DB::table('sequences')->where('name', $prefix)->lockForUpdate()->first();

            if (! $row) {
                DB::table('sequences')->insert(['name' => $prefix, 'next_number' => 2]);
                $number = 1;
            } else {
                $number = (int) $row->next_number;
                DB::table('sequences')->where('name', $prefix)->update(['next_number' => $number + 1]);
            }

            return sprintf('%s-%06d', $prefix, $number);
        });
    }
}
