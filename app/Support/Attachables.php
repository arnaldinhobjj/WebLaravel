<?php

namespace App\Support;

use App\Models\BuildingCertificate;
use App\Models\CardTransaction;
use App\Models\EmailTemplate;
use App\Models\EquipmentCalibration;
use App\Models\ExpenseClaim;
use App\Models\FloorPlan;
use App\Models\Incident;
use App\Models\InsurancePolicy;
use App\Models\LevExamination;
use App\Models\LiftingExamination;
use App\Models\Material;
use App\Models\PettyCashEntry;
use App\Models\PressureExamination;
use App\Models\StoredFile;
use App\Models\Substance;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Workflows\WorkflowRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * The pages files can be attached to, and who may see, add and remove their
 * attachments. Attachments follow the page: whoever can see a ticket sees its
 * attachments.
 *
 * To give another page attachments: add a type here (how to find the record,
 * who may view and attach, and where it lives), then put
 * `<x-attachments type="…" :id="…" />` on its page.
 */
class Attachables
{
    /** @var array<string, string> type => label */
    public const TYPES = [
        'ticket' => 'Ticket',
        'ticket_reply' => 'Ticket reply',
        'email_template' => 'Email template',
        'shared_action' => 'Shared action',
        'material' => 'Material',
        'expense' => 'Expense claim',
        'substance' => 'Hazardous substance',
        'petty_cash' => 'Petty cash receipt',
        'calibration' => 'Calibration certificate',
        'card_transaction' => 'Card receipt',
        'building_certificate' => 'Building certificate',
        'insurance_policy' => 'Insurance policy',
        'lifting_examination' => 'Lifting examination report',
        'lev_examination' => 'Local exhaust ventilation examination report',
        'pressure_examination' => 'Pressure examination report',
        'incident' => 'Incident',
        'floor_plan' => 'Floor plan',
    ];

    /**
     * The record behind an attachment target, or null if it doesn't exist.
     */
    public static function find(string $type, string $id): mixed
    {
        return match ($type) {
            'ticket' => ctype_digit($id) ? Ticket::find((int) $id) : null,
            'ticket_reply' => ctype_digit($id) ? TicketActivity::where('type', 'comment')->find((int) $id) : null,
            'email_template' => ctype_digit($id) ? EmailTemplate::find((int) $id) : null,
            'shared_action' => app(WorkflowRepository::class)->sharedFilePath($id) !== null ? $id : null,
            'material' => ctype_digit($id) ? Material::find((int) $id) : null,
            'expense' => ctype_digit($id) ? ExpenseClaim::find((int) $id) : null,
            'substance' => ctype_digit($id) ? Substance::find((int) $id) : null,
            'petty_cash' => ctype_digit($id) ? PettyCashEntry::where('kind', 'spend')->find((int) $id) : null,
            'calibration' => ctype_digit($id) ? EquipmentCalibration::find((int) $id) : null,
            'card_transaction' => ctype_digit($id) ? CardTransaction::with('card')->find((int) $id) : null,
            'building_certificate' => ctype_digit($id) ? BuildingCertificate::find((int) $id) : null,
            'insurance_policy' => ctype_digit($id) ? InsurancePolicy::find((int) $id) : null,
            'lifting_examination' => ctype_digit($id) ? LiftingExamination::find((int) $id) : null,
            'lev_examination' => ctype_digit($id) ? LevExamination::find((int) $id) : null,
            'pressure_examination' => ctype_digit($id) ? PressureExamination::find((int) $id) : null,
            'incident' => ctype_digit($id) ? Incident::find((int) $id) : null,
            'floor_plan' => ctype_digit($id) ? FloorPlan::find((int) $id) : null,
            default => null,
        };
    }

    /**
     * Locks the record a file is attached to until the current transaction
     * ends, for pages whose own actions depend on their attachments. An
     * expense claim is locked so removing a receipt can't race its approval.
     */
    public static function lockOwner(string $type, string $id): void
    {
        if ($type === 'expense' && ctype_digit($id)) {
            ExpenseClaim::whereKey((int) $id)->lockForUpdate()->first();
        }
        if ($type === 'card_transaction' && ctype_digit($id)) {
            CardTransaction::whereKey((int) $id)->lockForUpdate()->first();
        }
    }

    public static function canView(User $person, string $type, string $id): bool
    {
        $record = self::find($type, $id);

        return $record !== null && match ($type) {
            'ticket' => $person->can('tickets.view') && $record->isVisibleTo($person),
            'ticket_reply' => $person->can('tickets.view') && $record->ticket !== null && $record->ticket->isVisibleTo($person),
            'email_template' => $person->can('email_templates.view'),
            'shared_action' => $person->can('shared_actions.view'),
            'material' => $person->can('materials.view'),
            'expense' => $record->isVisibleTo($person),
            'substance' => $person->can('substances.view'),
            'petty_cash' => $person->can('petty_cash.view'),
            'calibration' => $person->can('equipment.view'),
            'card_transaction' => $person->can('card_transactions.view') && $record->isVisibleTo($person),
            'building_certificate' => $person->can('building_certificates.view'),
            'insurance_policy' => $person->can('insurance.view'),
            'lifting_examination' => $person->can('lifting.view'),
            'lev_examination' => $person->can('lev.view'),
            'pressure_examination' => $person->can('pressure.view'),
            'incident' => $person->can('incidents.view') && $record->isVisibleTo($person),
            'floor_plan' => $person->can('desks.view') || $person->can('rooms.view'),
        };
    }

    /**
     * Adding files from the attachments box. Reply attachments are only added
     * together with the reply.
     */
    public static function canAttach(User $person, string $type, string $id): bool
    {
        return self::canView($person, $type, $id) && match ($type) {
            'ticket' => $person->can('tickets.reply'),
            'email_template' => $person->can('email_templates.edit'),
            'shared_action' => $person->can('shared_actions.edit'),
            'material' => $person->can('materials.edit'),
            'expense' => self::find($type, $id)->canBeCancelledBy($person),
            'substance' => $person->can('substances.edit'),
            'petty_cash' => $person->can('petty_cash.edit'),
            'calibration' => $person->can('equipment.edit'),
            'card_transaction' => self::find($type, $id)->canBeExplainedBy($person),
            'building_certificate' => $person->can('building_certificates.edit'),
            'insurance_policy' => $person->can('insurance.edit'),
            'lifting_examination' => $person->can('lifting.edit'),
            'lev_examination' => $person->can('lev.edit'),
            'pressure_examination' => $person->can('pressure.edit'),
            // Photos of what happened: the reporter, or whoever investigates.
            'incident' => $person->can('incidents.edit') || self::find($type, $id)->reported_by_id === $person->id,
            'floor_plan' => $person->can('desks.edit'),
            default => false,
        };
    }

    /**
     * Whoever added a file may remove it; so may people who can edit the page.
     */
    public static function canDelete(User $person, StoredFile $file): bool
    {
        $type = (string) $file->attachable_type;
        $id = (string) $file->attachable_id;

        if (! self::canView($person, $type, $id)) {
            return false;
        }

        // A decided expense keeps its receipts, as does an approved card payment.
        if ($type === 'expense') {
            return self::find($type, $id)->canBeCancelledBy($person);
        }
        if ($type === 'card_transaction') {
            return self::find($type, $id)->canBeExplainedBy($person);
        }

        return $file->created_by === $person->id || match ($type) {
            'ticket', 'ticket_reply' => $person->can('tickets.edit'),
            'email_template' => $person->can('email_templates.edit'),
            'shared_action' => $person->can('shared_actions.edit'),
            'material' => $person->can('materials.edit'),
            'substance' => $person->can('substances.edit'),
            'petty_cash' => $person->can('petty_cash.edit'),
            'calibration' => $person->can('equipment.edit'),
            'building_certificate' => $person->can('building_certificates.edit'),
            'insurance_policy' => $person->can('insurance.edit'),
            'lifting_examination' => $person->can('lifting.edit'),
            'lev_examination' => $person->can('lev.edit'),
            'pressure_examination' => $person->can('pressure.edit'),
            'incident' => $person->can('incidents.edit'),
            'floor_plan' => $person->can('desks.edit'),
            default => false,
        };
    }

    /**
     * The page an attachment belongs to.
     */
    public static function url(string $type, string $id): string
    {
        return match ($type) {
            'ticket' => route('tickets.show', (int) $id),
            'ticket_reply' => ($reply = self::find($type, $id)) ? route('tickets.show', $reply->ticket_id).'#reply-'.$id : route('tickets.index'),
            'email_template' => route('email-templates.edit', (int) $id),
            'shared_action' => route('actions.shared.show', $id),
            'material' => route('materials.show', (int) $id),
            'expense' => route('expenses.show', (int) $id),
            'card_transaction' => route('company-cards.lines.show', (int) $id),
            'substance' => route('substances.show', (int) $id),
            'calibration' => ($calibration = self::find($type, $id)) ? route('equipment.show', $calibration->equipment_id).'#calibration' : route('equipment.index'),
            'petty_cash' => ($entry = self::find($type, $id)) ? route('petty-cash.show', $entry->petty_cash_tin_id).'#entry-'.$id : route('petty-cash.index'),
            'building_certificate' => route('building-certificates.show', (int) $id),
            'insurance_policy' => route('insurance.show', (int) $id),
            'lifting_examination' => ($exam = self::find($type, $id)) ? route('lifting.show', $exam->lifting_equipment_id).'#examinations' : route('lifting.index'),
            'lev_examination' => ($exam = self::find($type, $id)) ? route('lev.show', $exam->lev_system_id).'#examinations' : route('lev.index'),
            'pressure_examination' => ($exam = self::find($type, $id)) ? route('pressure.show', $exam->pressure_system_id).'#examinations' : route('pressure.index'),
            'incident' => route('incidents.show', (int) $id),
            'floor_plan' => route('floor-plans.show', (int) $id),
            default => route('dashboard'),
        };
    }

    /**
     * Attachments of several records of one type, oldest first, keyed by the
     * record's id as a string.
     *
     * @param  iterable<int|string>  $ids
     * @return \Illuminate\Support\Collection<string, Collection<int, StoredFile>>
     */
    public static function filesForEach(string $type, iterable $ids): \Illuminate\Support\Collection
    {
        $ids = collect($ids)->map(fn (int|string $id): string => (string) $id)->all();

        return StoredFile::where('attachable_type', $type)->whereIn('attachable_id', $ids)->orderBy('id')->get()->groupBy('attachable_id');
    }

    /**
     * Attachments of one page, oldest first.
     *
     * @return Collection<int, StoredFile>
     */
    public static function filesFor(string $type, string|int $id): Collection
    {
        return StoredFile::where('attachable_type', $type)->where('attachable_id', (string) $id)
            ->with('creator')->orderBy('id')->get();
    }
}
