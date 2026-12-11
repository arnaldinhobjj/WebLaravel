<?php

namespace App\Services;

use App\Models\DrivingLicenceCheck;
use App\Models\DseAssessment;
use App\Models\ForkliftOperator;
use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\RightToWorkCheck;
use App\Models\SafetyRoleHolder;
use App\Models\SiteInduction;
use App\Models\TrainingRecord;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * The checks on one person that the viewer may see: right to work, driver
 * check, forklift licence, site induction, DSE assessment, health
 * surveillance and the safety roles they hold. Each row says how it stands:
 * 'bad' needs doing now, 'warn' is due soon and 'ok' is in date.
 */
final class PersonChecks
{
    public function __construct(private User $person, private User $viewer) {}

    /**
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    public function rows(): array
    {
        return [
            ...$this->rightToWork(),
            ...$this->driverCheck(),
            ...$this->forkliftLicence(),
            ...$this->induction(),
            ...$this->dse(),
            ...$this->healthSurveillance(),
            ...$this->safetyRoles(),
        ];
    }

    /**
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    private function rightToWork(): array
    {
        if (! $this->viewer->can('right_to_work.view')) {
            return [];
        }

        $check = RightToWorkCheck::whereBelongsTo($this->person)->latest('checked_on')->latest('id')->first();
        $url = route('right-to-work.show', $this->person);

        if ($check === null) {
            return [['label' => 'Right to work', 'detail' => 'No check on file', 'state' => 'bad', 'url' => $url]];
        }

        return [['label' => 'Right to work', 'url' => $url, ...match ($check->status()) {
            'expired' => ['detail' => 'Permission ran out '.$this->date($check->expires_on), 'state' => 'bad'],
            'due' => ['detail' => 'Permission runs out '.$this->date($check->expires_on), 'state' => 'warn'],
            default => ['detail' => 'Checked '.$this->date($check->checked_on).($check->expires_on ? ', until '.$this->date($check->expires_on) : ', no time limit'), 'state' => 'ok'],
        }]];
    }

    /**
     * Only for people who have had a driver check: not everyone drives.
     *
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    private function driverCheck(): array
    {
        if (! $this->viewer->can('driving_licences.view')) {
            return [];
        }

        $check = DrivingLicenceCheck::whereBelongsTo($this->person)->latest('checked_on')->latest('id')->first();
        if ($check === null) {
            return [];
        }

        return [['label' => 'Driver check', 'url' => route('driving-licences.show', $this->person), ...match ($check->status()) {
            'invalid' => ['detail' => 'Not allowed to drive (checked '.$this->date($check->checked_on).')', 'state' => 'bad'],
            'expired' => ['detail' => 'Licence ran out '.$this->date($check->licence_expires_on), 'state' => 'bad'],
            'overdue' => ['detail' => 'Check was due '.$this->date($check->nextCheckOn()), 'state' => 'bad'],
            'due' => ['detail' => 'Check due '.$this->date($check->nextCheckOn()), 'state' => 'warn'],
            default => ['detail' => "{$check->points} ".str('point')->plural($check->points).', next check '.$this->date($check->nextCheckOn()), 'state' => 'ok'],
        }]];
    }

    /**
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    private function forkliftLicence(): array
    {
        if (! $this->viewer->can('forklifts.view')) {
            return [];
        }

        $licence = ForkliftOperator::whereBelongsTo($this->person)->first();
        if ($licence === null) {
            return [];
        }

        return [['label' => 'Forklift licence', 'url' => route('forklifts.index', ['tab' => 'operators']), ...match ($licence->status()) {
            'expired' => ['detail' => 'Ran out '.$this->date($licence->expires_on).', must not drive', 'state' => 'bad'],
            'expiring' => ['detail' => $licence->kindLabels().', runs out '.$this->date($licence->expires_on), 'state' => 'warn'],
            default => ['detail' => $licence->kindLabels().', until '.$this->date($licence->expires_on), 'state' => 'ok'],
        }]];
    }

    /**
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    private function induction(): array
    {
        if (! $this->viewer->can('inductions.view')) {
            return [];
        }

        $induction = SiteInduction::whereBelongsTo($this->person)->latest('inducted_on')->latest('id')->first();
        $url = route('inductions.index');

        return match (true) {
            $induction === null => [['label' => 'Site induction', 'detail' => 'Not inducted', 'state' => 'bad', 'url' => $url]],
            $induction->isExpired() => [['label' => 'Site induction', 'detail' => 'Ran out '.$this->date($induction->expires_on), 'state' => 'bad', 'url' => $url]],
            $induction->isExpiringSoon() => [['label' => 'Site induction', 'detail' => 'Runs out '.$this->date($induction->expires_on), 'state' => 'warn', 'url' => $url]],
            default => [['label' => 'Site induction', 'detail' => 'Inducted '.$this->date($induction->inducted_on).', until '.$this->date($induction->expires_on), 'state' => 'ok', 'url' => $url]],
        };
    }

    /**
     * Their own assessment, or anyone's for those who review them.
     *
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    private function dse(): array
    {
        $isSelf = $this->viewer->is($this->person);
        if (! ($isSelf ? $this->viewer->can('dse.view') : $this->viewer->can('dse.edit'))) {
            return [];
        }

        $assessment = DseAssessment::whereBelongsTo($this->person)->latest('completed_on')->latest('id')->first();
        $url = $isSelf ? route('dse.index') : route('dse.index', ['tab' => 'review']);

        return match (true) {
            $assessment === null => [['label' => 'DSE assessment', 'detail' => 'Not done yet', 'state' => 'warn', 'url' => $url]],
            $assessment->nextDueOn()->lt(today()) => [['label' => 'DSE assessment', 'detail' => 'Was due '.$this->date($assessment->nextDueOn()), 'state' => 'bad', 'url' => $url]],
            $assessment->needsReview() => [['label' => 'DSE assessment', 'detail' => "{$assessment->issue_count} ".str('issue')->plural($assessment->issue_count).' waiting for review', 'state' => 'warn', 'url' => $url]],
            default => [['label' => 'DSE assessment', 'detail' => 'Done '.$this->date($assessment->completed_on).', next '.$this->date($assessment->nextDueOn()), 'state' => 'ok', 'url' => $url]],
        };
    }

    /**
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    private function healthSurveillance(): array
    {
        if (! $this->viewer->can('health_surveillance.view')) {
            return [];
        }

        $enrolments = HealthSurveillanceEnrolment::withLastChecks(HealthSurveillanceEnrolment::whereBelongsTo($this->person)->orderBy('kind')->get());
        $url = route('health-surveillance.show', $this->person);

        return $enrolments->map(function (HealthSurveillanceEnrolment $enrolment) use ($url): array {
            $label = 'Health: '.(HealthSurveillanceCheck::KINDS[$enrolment->kind]['label'] ?? $enrolment->kind);
            $check = $enrolment->lastCheck();

            return ['label' => $label, 'url' => $url, ...match ($enrolment->status()) {
                'never' => ['detail' => 'Not checked yet', 'state' => 'bad'],
                'refer' => ['detail' => 'Referred after the last check', 'state' => 'bad'],
                'overdue' => ['detail' => 'Was due '.$this->date($check->next_due_on), 'state' => 'bad'],
                'due' => ['detail' => 'Due '.$this->date($check->next_due_on), 'state' => 'warn'],
                default => ['detail' => 'Next '.$this->date($check->next_due_on), 'state' => 'ok'],
            }];
        })->values()->all();
    }

    /**
     * First aider, fire marshal and other roles, with their certificate.
     *
     * @return list<array{label: string, detail: string, state: 'ok'|'warn'|'bad', url: ?string}>
     */
    private function safetyRoles(): array
    {
        if (! $this->viewer->can('safety_roles.view')) {
            return [];
        }

        $holders = SafetyRoleHolder::with(['role', 'building:id,name'])->whereBelongsTo($this->person)->get();
        $courseIds = $holders->pluck('role.training_course_id')->filter()->unique()->values();
        $records = TrainingRecord::whereBelongsTo($this->person)->whereIn('training_course_id', $courseIds)->orderBy('completed_on')->orderBy('id')->get()->keyBy('training_course_id');

        return $holders->sortBy(fn (SafetyRoleHolder $holder): string => $holder->role->name.' '.$holder->building?->name)
            ->map(function (SafetyRoleHolder $holder) use ($records): array {
                $label = $holder->role->name.($holder->building ? " ({$holder->building->name})" : '');
                $record = $holder->role->training_course_id === null ? null : $records->get($holder->role->training_course_id);

                return ['label' => $label, 'url' => route('safety-roles.index'), ...match (true) {
                    $holder->role->training_course_id === null => ['detail' => 'No certificate needed', 'state' => 'ok'],
                    $record === null => ['detail' => 'Not trained yet', 'state' => 'bad'],
                    $record->state() === 'expired' => ['detail' => 'Certificate ran out '.$this->date($record->expires_on), 'state' => 'bad'],
                    $record->state() === 'expiring' => ['detail' => 'Certificate runs out '.$this->date($record->expires_on), 'state' => 'warn'],
                    default => ['detail' => $record->expires_on ? 'Certificate until '.$this->date($record->expires_on) : 'Trained', 'state' => 'ok'],
                }];
            })->values()->all();
    }

    private function date(CarbonInterface $date): string
    {
        return $date->format('j M Y');
    }
}
