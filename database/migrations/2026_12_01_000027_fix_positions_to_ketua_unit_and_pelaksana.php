<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Staff positions (Jabatan) are fixed to two: Ketua Unit and Pelaksana (App\Support\Positions). Staff on any other
 * position move to Pelaksana; other positions are deleted, or deactivated when assessments still reference them
 * (each assessment keeps its own position name snapshot, so history is unchanged).
 */
return new class extends Migration
{
    private const FIXED = ['KETUA-UNIT' => 'Ketua Unit', 'PELAKSANA' => 'Pelaksana'];

    public function up(): void
    {
        DB::transaction(function () {
            $ids = [];
            foreach (self::FIXED as $code => $name) {
                $row = DB::table('positions')->where('code', $code)->first()
                    ?? DB::table('positions')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->orderBy('id')->first();
                if ($row) {
                    DB::table('positions')->where('id', $row->id)->update(['code' => $code, 'name' => $name, 'is_active' => true]);
                    $ids[$code] = (int) $row->id;
                } else {
                    $ids[$code] = (int) DB::table('positions')->insertGetId(['code' => $code, 'name' => $name, 'is_active' => true]);
                }
            }
            DB::table('employees')->whereNotIn('position_id', array_values($ids))->update(['position_id' => $ids['PELAKSANA']]);
            $others = DB::table('positions')->whereNotIn('id', array_values($ids))->pluck('id');
            $used = DB::table('assessments')->whereIn('position_id', $others)->distinct()->pluck('position_id')->all();
            DB::table('positions')->whereIn('id', $others)->whereNotIn('id', $used)->delete();
            DB::table('positions')->whereIn('id', $used)->update(['is_active' => false]);
        });
    }

    /** The previous positions of each staff member are not kept, so this change is not reversed. */
    public function down(): void {}
};
