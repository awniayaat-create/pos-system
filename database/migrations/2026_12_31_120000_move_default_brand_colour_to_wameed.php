<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

/**
 * The default brand colour became the cobalt of the Wameed apps. Saving the settings page stored the old
 * default too, so shops that never picked a colour follow; a colour a shop picked itself is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (strtolower((string) (Setting::query()->where('key', 'appearance.primary_color')->first()?->value)) === '#4f46e5') {
            Setting::forget('appearance.primary_color');
        }
    }

    public function down(): void {}
};
