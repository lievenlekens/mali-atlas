<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Instellingen uit de database, altijd versleuteld bewaard. */
class Settings
{
    public static function get(string $key): ?string
    {
        if (! Schema::hasTable('settings')) {
            return null;
        }
        $v = DB::table('settings')->where('key', $key)->value('value');
        try {
            return $v === null ? null : Crypt::decryptString($v);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function set(string $key, ?string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], [
            'value' => $value === null || $value === '' ? null : Crypt::encryptString($value),
            'updated_at' => now(), 'created_at' => now(),
        ]);
    }
}
