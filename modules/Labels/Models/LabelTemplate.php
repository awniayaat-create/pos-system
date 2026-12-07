<?php

namespace Modules\Labels\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Labels\Support\LabelDesign;

/** A label size and design: a roll for a label printer, or a sheet of stickers for an office printer. */
class LabelTemplate extends Model
{
    protected $fillable = ['name', 'media', 'width_mm', 'height_mm', 'gap_mm', 'columns', 'rows', 'margin_top_mm', 'margin_start_mm', 'spacing_x_mm', 'spacing_y_mm', 'printer', 'is_default', 'design'];

    protected function casts(): array
    {
        return [
            'width_mm' => 'float', 'height_mm' => 'float', 'gap_mm' => 'float',
            'margin_top_mm' => 'float', 'margin_start_mm' => 'float', 'spacing_x_mm' => 'float', 'spacing_y_mm' => 'float',
            'columns' => 'integer', 'rows' => 'integer', 'is_default' => 'boolean', 'design' => 'array',
        ];
    }

    public function toRow(): array
    {
        return [
            'id' => $this->id, 'name' => __($this->name), 'media' => $this->media,
            'width_mm' => $this->width_mm, 'height_mm' => $this->height_mm, 'gap_mm' => $this->gap_mm,
            'columns' => $this->columns, 'rows' => $this->rows,
            'margin_top_mm' => $this->margin_top_mm, 'margin_start_mm' => $this->margin_start_mm,
            'spacing_x_mm' => $this->spacing_x_mm, 'spacing_y_mm' => $this->spacing_y_mm,
            'printer' => $this->printer, 'is_default' => $this->is_default,
            'design' => LabelDesign::normalize($this->design ?? []),
        ];
    }
}
