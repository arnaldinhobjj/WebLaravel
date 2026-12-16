<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ExportFormatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_csv_export_also_comes_as_excel_and_pdf_with_the_same_columns(): void
    {
        $this->travelTo('2026-12-10 09:00');
        $me = User::factory()->withPermissions('visitors.view')->create();
        Visitor::factory()->create(['name' => '=HYPERLINK("x")', 'company' => 'Acme & Sons']);

        $this->actingAs($me)->get(route('visitors.index'))->assertOk()
            ->assertSee(route('visitors.export', ['view' => 'today']).'&amp;format=xlsx', false)
            ->assertSee(route('visitors.export', ['view' => 'today']).'&amp;format=pdf', false);
        $this->get(route('reports.exports'))->assertSee(route('visitors.export', ['view' => 'all']).'&amp;format=pdf', false);

        $csv = $this->get(route('visitors.export', ['view' => 'all']))->assertOk()->streamedContent();
        $this->assertStringStartsWith('Visitor,Company,Host', $csv);

        $xlsx = $this->get(route('visitors.export', ['view' => 'all', 'format' => 'xlsx']))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertMatchesRegularExpression('/filename="visitors-[\d-]+\.xlsx"/', $xlsx->headers->get('Content-Disposition'));
        $sheet = $this->sheet($xlsx->getContent());
        $this->assertStringContainsString('<t xml:space="preserve">Visitor</t>', $sheet);
        $this->assertStringContainsString('<t xml:space="preserve">=HYPERLINK(&quot;x&quot;)</t>', $sheet);
        $this->assertStringContainsString('<t xml:space="preserve">Acme &amp; Sons</t>', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);

        $pdf = $this->get(route('visitors.export', ['view' => 'all', 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('(Visitor) Tj', $pdf);
        $this->assertStringContainsString('/MediaBox [0 0 842 595]', $pdf);

        // Pages that aren't CSV downloads ignore the format.
        $this->get(route('visitors.index', ['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
    }

    private function sheet(string $xlsx): string
    {
        $path = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $xlsx);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        return $sheet;
    }
}
