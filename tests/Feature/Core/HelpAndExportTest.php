<?php

namespace Tests\Feature\Core;

use App\Core\Export\Xlsx;
use App\Http\Controllers\HelpController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class HelpAndExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_user_can_read_the_guide(): void
    {
        $cashier = User::factory()->role('cashier')->create();
        $this->actingAs($cashier)->get(route('help'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Help')
                ->where('title', 'دليل استخدام نقطة')
                ->where('sections.0.title', 'البداية')
                ->where('sections', fn ($s) => count($s) >= 10));

        // No Kurdish guide yet: the Arabic one is shown.
        $this->assertSame('البداية', HelpController::guide('ckb')['sections'][0]['title']);
        $this->assertStringContainsString('<strong>', HelpController::guide('ar')['sections'][0]['html']);
    }

    public function test_xlsx_writer_makes_a_valid_workbook(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'x');
        (new Xlsx(rtl: true))
            ->sheet('مبيعات', ['التاريخ', 'المبلغ'], [['2026-12-01', 25000], ['<&>"', 1.5], [null, 0]])
            ->sheet('مبيعات', ['a'], [])
            ->save($path);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'] as $part) {
            $xml = $zip->getFromName($part);
            $this->assertNotFalse($xml, $part);
            $this->assertNotFalse(simplexml_load_string($xml), "$part is valid XML");
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('rightToLeft="1"', $sheet);
        $this->assertStringContainsString('<c r="B2"><v>25000</v></c>', $sheet);
        $this->assertStringContainsString('&lt;&amp;&gt;&quot;', $sheet);
        $this->assertStringContainsString('name="مبيعات 2"', $zip->getFromName('xl/workbook.xml'));
        $zip->close();
        unlink($path);

        $this->assertSame(['A', 'Z', 'AA', 'AZ', 'BA'], array_map([Xlsx::class, 'column'], [0, 25, 26, 51, 52]));
    }
}
