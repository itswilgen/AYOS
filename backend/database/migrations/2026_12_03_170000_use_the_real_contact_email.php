<?php

use App\Services\ReferenceCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first contact address was on a domain AYOS does not own. It moves to the live domain, unless an admin
 * already chose another address in Settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->change('hello@ayos.ph', 'hello@ayosofficial.com');
    }

    public function down(): void
    {
        $this->change('hello@ayosofficial.com', 'hello@ayos.ph');
    }

    private function change(string $from, string $to): void
    {
        // Compared here and not in SQL: PostgreSQL has no "=" for json columns.
        $setting = DB::table('system_settings')->where('key', 'support_email');
        if (json_decode((string) $setting->value('value')) === $from) {
            $setting->update(['value' => json_encode($to), 'updated_at' => now()]);
        }
        ReferenceCache::clear(ReferenceCache::SETTINGS);
    }
};
