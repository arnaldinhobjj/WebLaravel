<?php

namespace App\Services;

use App\Http\Controllers\TrainingController;
use App\Models\AccessCredential;
use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\FgasUnit;
use App\Models\FireRiskAssessment;
use App\Models\Incident;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\MaintenanceLog;
use App\Models\MaintenanceTask;
use App\Models\Meter;
use App\Models\Patrol;
use App\Models\PatrolRoute;
use App\Models\PressureSystem;
use App\Models\RackingRun;
use App\Models\TrainingRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The figures behind the compliance report: what is out of date or still
 * open across training, maintenance, incidents, patrols, meters, access,
 * building certificates, fire risk assessments, statutory examinations
 * (LOLER, LEV, pressure systems), F-gas checks and racking, and how the
 * last few months went.
 */
class ComplianceReport
{
    /** How far back "recent" patrols go. */
    public const RECENT_DAYS = 30;

    /** How many months the trend shows, this one included. */
    public const TREND_MONTHS = 6;

    /**
     * Each figure, with whether it needs attention and the page that lists it.
     *
     * @return list<array{key: string, label: string, value: int|null, detail: string, attention: bool, route: string, params: array<string, string>, permission: string}>
     */
    public function figures(): array
    {
        $expiredTraining = TrainingController::latestRecords()->filter(fn (TrainingRecord $record): bool => $record->state() === 'expired');
        $openIncidents = Incident::where('status', '!=', 'closed')->get(['id', 'severity']);
        $seriousOpen = $openIncidents->whereIn('severity', ['high', 'critical'])->count();
        $lastInjury = Incident::where('type', 'injury')->max('occurred_at');
        $daysSinceInjury = $lastInjury === null ? null : (int) Carbon::parse($lastInjury)->startOfDay()->diffInDays(today());
        $recentPatrols = Patrol::whereNotNull('finished_at')->where('finished_at', '>=', now()->subDays(self::RECENT_DAYS));
        $overdueRoutes = PatrolRoute::with('lastPatrol')->get()->filter(fn (PatrolRoute $route): bool => $route->isOverdue())->count();
        $overdueMeters = Meter::with('latestReading')->get()->filter(fn (Meter $meter): bool => $meter->isReadingOverdue())->count();
        $toCollect = AccessCredential::inTab('collect')->count();

        return [
            [
                'key' => 'training', 'label' => 'Expired training', 'value' => $expiredTraining->count(),
                'detail' => $expiredTraining->count() === 0 ? 'Everyone’s courses are in date.' : $expiredTraining->pluck('user_id')->unique()->count().' '.str('person')->plural($expiredTraining->pluck('user_id')->unique()->count()).' to retrain.',
                'attention' => $expiredTraining->isNotEmpty(), 'route' => 'training.index', 'params' => ['problems' => '1'], 'permission' => 'training.view',
            ],
            [
                'key' => 'maintenance', 'label' => 'Overdue maintenance', 'value' => $overdue = MaintenanceTask::where('next_due_on', '<', today())->count(),
                'detail' => $overdue === 0 ? 'Every task is on schedule.' : 'Tasks past their due date.',
                'attention' => $overdue > 0, 'route' => 'maintenance.index', 'params' => [], 'permission' => 'maintenance.view',
            ],
            [
                'key' => 'incidents', 'label' => 'Open incidents', 'value' => $openIncidents->count(),
                'detail' => $seriousOpen > 0 ? "{$seriousOpen} high or critical." : 'None high or critical.',
                'attention' => $seriousOpen > 0, 'route' => 'incidents.index', 'params' => [], 'permission' => 'incidents.view',
            ],
            [
                'key' => 'injury', 'label' => 'Days since the last injury', 'value' => $daysSinceInjury,
                'detail' => $lastInjury === null ? 'No injury recorded.' : 'Last on '.Carbon::parse($lastInjury)->format('j M Y').'.',
                'attention' => $daysSinceInjury !== null && $daysSinceInjury < self::RECENT_DAYS, 'route' => 'incidents.index', 'params' => ['tab' => 'all', 'type' => 'injury'], 'permission' => 'incidents.view',
            ],
            [
                'key' => 'patrols', 'label' => 'Checkpoints missed', 'value' => $missed = (int) (clone $recentPatrols)->sum('missed_count'),
                'detail' => 'In '.(clone $recentPatrols)->count().' patrols over '.self::RECENT_DAYS.' days.'.($overdueRoutes > 0 ? " {$overdueRoutes} ".str('route')->plural($overdueRoutes).' overdue.' : ''),
                'attention' => $missed > 0 || $overdueRoutes > 0, 'route' => 'patrols.index', 'params' => [], 'permission' => 'patrols.view',
            ],
            [
                'key' => 'meters', 'label' => 'Overdue meter readings', 'value' => $overdueMeters,
                'detail' => $overdueMeters === 0 ? 'Every meter was read on time.' : 'Meters not read when due.',
                'attention' => $overdueMeters > 0, 'route' => 'utilities.index', 'params' => [], 'permission' => 'utilities.view',
            ],
            [
                'key' => 'access', 'label' => 'Badges and keys to collect', 'value' => $toCollect,
                'detail' => $toCollect === 0 ? 'Nothing expired is still out.' : 'Expired, and not returned yet.',
                'attention' => $toCollect > 0, 'route' => 'access.index', 'params' => ['tab' => 'collect'], 'permission' => 'access.view',
            ],
            ...$this->safetyRegisters(),
        ];
    }

    /**
     * Building certificates, fire risk assessments, the statutory
     * examinations, F-gas checks and racking: what is out of date, failed
     * or never done.
     *
     * @return list<array{key: string, label: string, value: int|null, detail: string, attention: bool, route: string, params: array<string, string>, permission: string}>
     */
    private function safetyRegisters(): array
    {
        $byStatus = fn (Collection $items): Collection => $items->countBy(fn ($item): string => $item->status());
        $sum = fn (Collection $counts, array $statuses): int => (int) collect($statuses)->sum(fn (string $status): int => $counts[$status] ?? 0);
        $figure = fn (string $key, string $label, int $value, string $detail, string $route, string $permission): array => [
            'key' => $key, 'label' => $label, 'value' => $value, 'detail' => $detail, 'attention' => $value > 0, 'route' => $route, 'params' => [], 'permission' => $permission,
        ];

        $certificates = $byStatus(BuildingCertificate::current());
        $assessments = FireRiskAssessment::currentByBuilding();
        $reviewsLate = $assessments->filter(fn (FireRiskAssessment $assessment): bool => $assessment->reviewStatus() === 'overdue')->count();
        $withoutAssessment = Building::whereKeyNot($assessments->keys()->all())->count();
        $actionsLate = (int) $assessments->sum(fn (FireRiskAssessment $assessment): int => $assessment->overdueActionCount());
        $lifting = $byStatus(LiftingEquipment::with('lastExamination')->inUse()->get());
        $lev = $byStatus(LevSystem::with('lastExamination')->inUse()->get());
        $pressure = $byStatus(PressureSystem::with('lastExamination')->inUse()->get());
        $fgasUnits = FgasUnit::with('lastCheck')->inUse()->get();
        $fgas = $byStatus($fgasUnits);
        $noLeakDetection = $fgasUnits->filter(fn (FgasUnit $unit): bool => $unit->needsLeakDetection())->count();
        $racking = $byStatus(RackingRun::with(['lastInspection', 'lastExpertInspection', 'openDamages'])->inUse()->get());
        $listed = fn (array $parts): string => collect($parts)->filter(fn (int $count): bool => $count > 0)->map(fn (int $count, string $what): string => $count.' '.$what)->implode(', ');

        return [
            $figure('certificates', 'Building certificates out of date', $value = $sum($certificates, ['expired', 'unsatisfactory']),
                $value === 0 ? 'Every certificate is in date and satisfactory.' : $listed(['expired' => $certificates['expired'] ?? 0, 'unsatisfactory' => $certificates['unsatisfactory'] ?? 0]).'.',
                'building-certificates.index', 'building_certificates.view'),
            [
                ...$figure('fire_risk', 'Fire risk assessments late', $reviewsLate + $withoutAssessment,
                    $reviewsLate + $withoutAssessment + $actionsLate === 0 ? 'Every building’s assessment and its actions are in date.' : ucfirst($listed([str('review')->plural($reviewsLate).' overdue' => $reviewsLate, str('building')->plural($withoutAssessment).' without one' => $withoutAssessment, str('action')->plural($actionsLate).' overdue' => $actionsLate])).'.',
                    'fire-risk.index', 'fire_safety.view'),
                'attention' => $reviewsLate + $withoutAssessment + $actionsLate > 0,
            ],
            $figure('lifting', 'Lifting equipment not fit to use', $value = $sum($lifting, ['unsafe', 'never', 'overdue', 'repair_overdue']),
                $value === 0 ? 'Every item is examined and in date.' : ucfirst($listed(['failed' => $lifting['unsafe'] ?? 0, 'not examined' => $lifting['never'] ?? 0, 'overdue' => $lifting['overdue'] ?? 0, 'with repairs late' => $lifting['repair_overdue'] ?? 0])).'.',
                'lifting.index', 'lifting.view'),
            $figure('lev', 'Extraction (LEV) out of date', $value = $sum($lev, ['failed', 'never', 'overdue']),
                $value === 0 ? 'Every system passed and is in date.' : ucfirst($listed(['failed' => $lev['failed'] ?? 0, 'not examined' => $lev['never'] ?? 0, 'overdue' => $lev['overdue'] ?? 0])).'.',
                'lev.index', 'lev.view'),
            $figure('pressure', 'Pressure systems out of date', $value = $sum($pressure, ['unsafe', 'repairs', 'no_scheme', 'never', 'overdue']),
                $value === 0 ? 'Every system has a scheme and is in date.' : ucfirst($listed(['unsafe' => $pressure['unsafe'] ?? 0, 'with repairs late' => $pressure['repairs'] ?? 0, 'without a written scheme' => $pressure['no_scheme'] ?? 0, 'not examined' => $pressure['never'] ?? 0, 'overdue' => $pressure['overdue'] ?? 0])).'.',
                'pressure.index', 'pressure.view'),
            [
                ...$figure('fgas', 'F-gas units leaking or overdue', $value = $sum($fgas, ['leak', 'never', 'overdue']),
                    $value + $noLeakDetection === 0 ? 'Every unit is checked and in date.' : ucfirst($listed(['leaking' => $fgas['leak'] ?? 0, 'not checked' => $fgas['never'] ?? 0, 'overdue' => $fgas['overdue'] ?? 0, 'without the leak detection they need' => $noLeakDetection])).'.',
                    'fgas.index', 'fgas.view'),
                'attention' => $value + $noLeakDetection > 0,
            ],
            $figure('racking', 'Racking needing action', $value = $sum($racking, ['red', 'amber', 'never', 'overdue']),
                $value === 0 ? 'No open damage and inspections are in date.' : ucfirst($listed(['red (offload now)' => $racking['red'] ?? 0, 'amber' => $racking['amber'] ?? 0, 'not inspected' => $racking['never'] ?? 0, 'overdue' => $racking['overdue'] ?? 0])).'.',
                'racking.index', 'racking.view'),
        ];
    }

    /**
     * Per month, oldest first: incidents and injuries reported, maintenance
     * done, patrol checkpoints missed and training completed.
     *
     * @return array{months: list<Carbon>, rows: array<string, array{label: string, values: list<int>}>}
     */
    public function trend(): array
    {
        $first = today()->startOfMonth()->subMonths(self::TREND_MONTHS - 1);
        $months = collect(range(0, self::TREND_MONTHS - 1))->map(fn (int $offset): Carbon => $first->copy()->addMonths($offset));
        $perMonth = fn (Collection $dates): array => $months->map(fn (Carbon $month): int => $dates
            ->filter(fn ($date): bool => $date !== null && Carbon::parse($date)->format('Y-m') === $month->format('Y-m'))->count())->all();

        $incidents = Incident::where('occurred_at', '>=', $first)->get(['occurred_at', 'type']);
        $missed = Patrol::whereNotNull('finished_at')->where('finished_at', '>=', $first)->get(['finished_at', 'missed_count']);

        return [
            'months' => $months->all(),
            'rows' => [
                'incidents' => ['label' => 'Incidents reported', 'values' => $perMonth($incidents->pluck('occurred_at'))],
                'injuries' => ['label' => 'Injuries', 'values' => $perMonth($incidents->where('type', 'injury')->pluck('occurred_at'))],
                'maintenance' => ['label' => 'Maintenance done', 'values' => $perMonth(MaintenanceLog::where('done_on', '>=', $first)->pluck('done_on'))],
                'patrols' => ['label' => 'Checkpoints missed', 'values' => $months->map(fn (Carbon $month): int => (int) $missed
                    ->filter(fn (Patrol $patrol): bool => $patrol->finished_at->format('Y-m') === $month->format('Y-m'))->sum('missed_count'))->all()],
                'training' => ['label' => 'Training completed', 'values' => $perMonth(TrainingRecord::where('completed_on', '>=', $first)->pluck('completed_on'))],
            ],
        ];
    }
}
