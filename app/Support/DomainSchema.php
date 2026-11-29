<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DomainSchema
{
    /** Once v2 is seen it stays: the version row is never removed, so later calls in the request skip the check. */
    private static bool $ready = false;

    public static function ready(): bool
    {
        return self::$ready = self::$ready || (Schema::hasTable('domain_schema_versions') &&
            DB::table('domain_schema_versions')->where('version', '2.0.0')->exists());
    }
}
