<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The app is called Wameed now. A channel whose name the shop chose itself keeps it. */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename(['القلعة للتوصيل' => 'وميض للتوصيل', 'Qalaa delivery' => 'Wameed delivery', 'قەڵا بۆ گەیاندن' => 'وەمیض بۆ گەیاندن'], '#2340d9');
    }

    public function down(): void
    {
        $this->rename(['وميض للتوصيل' => 'القلعة للتوصيل', 'Wameed delivery' => 'Qalaa delivery', 'وەمیض بۆ گەیاندن' => 'قەڵا بۆ گەیاندن'], '#c2402a');
    }

    /** @param  array<string, string>  $names */
    private function rename(array $names, string $color): void
    {
        foreach ($names as $from => $to) {
            DB::table('channels')->where('code', 'qalaa')->where('name', $from)->update(['name' => $to, 'color' => $color]);
        }
    }
};
