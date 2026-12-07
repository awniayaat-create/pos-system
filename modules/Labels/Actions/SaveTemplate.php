<?php

namespace Modules\Labels\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Labels\Models\LabelTemplate;
use Modules\Labels\Support\LabelDesign;

/** Saves a label template; only one is the default. */
class SaveTemplate
{
    public function handle(LabelTemplate $template, array $data): LabelTemplate
    {
        $sheet = $data['media'] === 'sheet';

        return DB::transaction(function () use ($template, $data, $sheet) {
            $template->fill([
                ...$data,
                'gap_mm' => $sheet ? 0 : ($data['gap_mm'] ?? 2),
                'columns' => $sheet ? $data['columns'] : 1,
                'rows' => $sheet ? $data['rows'] : 1,
                'margin_top_mm' => $data['margin_top_mm'] ?? 0,
                'margin_start_mm' => $data['margin_start_mm'] ?? 0,
                'spacing_x_mm' => $data['spacing_x_mm'] ?? 0,
                'spacing_y_mm' => $data['spacing_y_mm'] ?? 0,
                'printer' => $sheet ? null : (($data['printer'] ?? '') ?: null),
                'is_default' => (bool) ($data['is_default'] ?? $template->is_default ?? false),
                'design' => LabelDesign::normalize($data['design']),
            ])->save();
            if ($template->is_default) {
                LabelTemplate::whereKeyNot($template->id)->update(['is_default' => false]);
            }

            return $template;
        });
    }
}
