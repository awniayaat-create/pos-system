<?php

namespace Modules\Labels\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Labels\Actions\SaveTemplate;
use Modules\Labels\Models\LabelTemplate;

/** Label sizes and designs, edited on the print page with a live preview. */
class TemplateController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $template = $this->save(new LabelTemplate, $request);

        return response()->json(['template' => $template->toRow()], 201);
    }

    public function update(Request $request, LabelTemplate $template): JsonResponse
    {
        return response()->json(['template' => $this->save($template, $request)->toRow()]);
    }

    public function destroy(LabelTemplate $template): JsonResponse
    {
        abort_if(LabelTemplate::count() <= 1, 422, __('Keep at least one template.'));
        $template->delete();
        if (! LabelTemplate::where('is_default', true)->exists()) {
            LabelTemplate::orderBy('id')->first()?->update(['is_default' => true]);
        }

        return response()->json(['ok' => true]);
    }

    private function save(LabelTemplate $template, Request $request): LabelTemplate
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'media' => ['required', Rule::in(['roll', 'sheet'])],
            'width_mm' => ['required', 'numeric', 'min:10', 'max:210'],
            'height_mm' => ['required', 'numeric', 'min:8', 'max:297'],
            'gap_mm' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'columns' => ['required_if:media,sheet', 'nullable', 'integer', 'min:1', 'max:10'],
            'rows' => ['required_if:media,sheet', 'nullable', 'integer', 'min:1', 'max:40'],
            'margin_top_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'margin_start_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'spacing_x_mm' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'spacing_y_mm' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'printer' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_\-]*$/'],
            'is_default' => ['boolean'],
            'design' => ['required', 'array'],
        ]);
        $sheet = $data['media'] === 'sheet';
        if ($sheet) {
            // The grid must fit on A4 (210×297).
            $w = ($data['margin_start_mm'] ?? 0) + $data['columns'] * $data['width_mm'] + ($data['columns'] - 1) * ($data['spacing_x_mm'] ?? 0);
            $h = ($data['margin_top_mm'] ?? 0) + $data['rows'] * $data['height_mm'] + ($data['rows'] - 1) * ($data['spacing_y_mm'] ?? 0);
            if ($w > 210.5 || $h > 297.5) {
                abort(response()->json(['message' => __('The labels do not fit on an A4 sheet.'), 'errors' => ['columns' => [__('The labels do not fit on an A4 sheet.')]]], 422));
            }
        }

        return app(SaveTemplate::class)->handle($template, $data);
    }
}
