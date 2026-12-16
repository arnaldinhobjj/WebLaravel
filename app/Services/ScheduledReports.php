<?php

namespace App\Services;

use App\Models\User;
use App\Support\Pdf;
use Carbon\CarbonImmutable;

/**
 * The reports someone can have emailed to them as a PDF, each built with
 * what that person may see.
 */
class ScheduledReports
{
    /** @var array<string, array{label: string, gate: string, route: string, frequencies: list<string>}> */
    public const REPORTS = [
        'compliance' => ['label' => 'Compliance', 'gate' => 'reports.compliance', 'route' => 'reports.compliance', 'frequencies' => ['weekly', 'monthly']],
        'expiring' => ['label' => 'Expiring soon', 'gate' => 'expiring-soon', 'route' => 'reports.expiring', 'frequencies' => ['weekly', 'monthly']],
        'safety_week' => ['label' => 'Safety week', 'gate' => 'safety-week', 'route' => 'reports.safety-week', 'frequencies' => ['weekly']],
    ];

    /**
     * The reports this person may have sent.
     *
     * @return array<string, array{label: string, gate: string, route: string, frequencies: list<string>}>
     */
    public static function for(User $person): array
    {
        return array_filter(self::REPORTS, fn (array $report): bool => $person->can($report['gate']));
    }

    /**
     * The PDF's file name and bytes.
     *
     * @return array{name: string, title: string, content: string}
     */
    public function build(User $person, string $report): array
    {
        $label = self::REPORTS[$report]['label'];
        $title = "{$label} report, ".today()->format('j M Y');
        $pdf = new Pdf($title);
        match ($report) {
            'compliance' => $this->compliance($pdf, $person),
            'expiring' => $this->expiring($pdf, $person),
            'safety_week' => $this->safetyWeek($pdf, $person),
        };

        return ['name' => str($label)->slug().'-'.today()->format('Y-m-d').'.pdf', 'title' => $title, 'content' => $pdf->render()];
    }

    private function compliance(Pdf $pdf, User $person): void
    {
        $report = app(ComplianceReport::class);
        $pdf->title('Compliance', 'What is out of date or still open, '.today()->format('j F Y').'.')->heading('Now');
        foreach ($report->figures() as $figure) {
            if (! $person->can($figure['permission'])) {
                continue;
            }
            $pdf->line(($figure['attention'] ? '! ' : '').$figure['label'].': '.($figure['value'] ?? '—').'. '.$figure['detail']);
        }

        $trend = $report->trend();
        $pdf->heading('Last '.count($trend['months']).' months');
        $pdf->line('Month: '.collect($trend['months'])->map->format('M')->implode(' · '), grey: true);
        foreach ($trend['rows'] as $row) {
            $pdf->line($row['label'].': '.implode(' · ', $row['values']));
        }
    }

    private function expiring(Pdf $pdf, User $person): void
    {
        $days = ExpiringSoon::DEFAULT_WINDOW;
        $items = (new ExpiringSoon($person))->items($days);
        $pdf->title('Expiring soon', "What runs out in the next {$days} days, or already has.");
        if ($items->isEmpty()) {
            $pdf->line('Nothing runs out in that time.');
        }
        foreach ($items->groupBy('source') as $source => $group) {
            $pdf->heading(ExpiringSoon::SOURCES[$source]['label']);
            foreach ($group as $item) {
                $pdf->line(($item['date']->lt(today()) ? 'Ran out ' : '').$item['date']->format('j M Y').' · '.$item['name'].($item['detail'] !== '' ? ' · '.$item['detail'] : ''));
            }
        }
    }

    private function safetyWeek(Pdf $pdf, User $person): void
    {
        $week = new SafetyWeek($person, CarbonImmutable::today()->subWeek());
        $pdf->title('Safety week', $week->start->format('j M').' to '.$week->end->format('j M Y').'.');
        foreach ($week->sections() as $section) {
            $pdf->heading($section['label']);
            foreach ($section['figures'] as $figure) {
                $pdf->line(($figure['bad'] ? '! ' : '').$figure['label'].': '.$figure['value']);
            }
            foreach ($section['items'] as $item) {
                $pdf->line($item['when']->format('D j M').' · '.$item['text'], grey: true);
            }
        }
    }
}
