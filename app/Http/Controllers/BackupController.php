<?php

namespace App\Http\Controllers;

use App\Models\BackupCheck;
use App\Models\BackupJob;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Backups: what is backed up, where to and how often, with regular checks
 * that they ran and test restores that prove they work. A failure tells
 * whoever looks after it.
 */
class BackupController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'retired' ? 'retired' : 'active';
        $relations = ['owner', 'latestCheck', 'latestBackupCheck', 'latestRestoreTest'];
        $active = BackupJob::with($relations)->where('status', 'active')->orderBy('name')->get();

        return view('backups.index', [
            'tab' => $tab,
            'jobs' => $tab === 'active' ? $active : BackupJob::with($relations)->where('status', 'retired')->orderBy('name')->get(),
            'failing' => $active->filter->isFailing()->count(),
            'checksDue' => $active->filter->isCheckDue()->count(),
            'restoresDue' => $active->filter->isRestoreTestDue()->count(),
            'offsite' => $active->where('offsite', true)->count(),
            'total' => $active->count(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $job = BackupJob::create([...$this->validated($request), 'status' => 'active']);

        return redirect()->route('backups.show', $job)->with('status', "{$job->name} added. Check it ran, and test a restore.");
    }

    public function show(BackupJob $backupJob): View
    {
        return view('backups.show', [
            'job' => $backupJob->load(['owner', 'latestCheck', 'latestBackupCheck', 'latestRestoreTest']),
            'history' => $backupJob->checks()->with('checkedBy')->orderByDesc('checked_on')->orderByDesc('id')->limit(100)->get(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, BackupJob $backupJob): RedirectResponse
    {
        abort_unless($backupJob->isActive(), 409, 'It has been retired.');
        $backupJob->update($this->validated($request, 'details'));

        return redirect()->route('backups.show', $backupJob)->with('status', 'Saved.');
    }

    /**
     * Records a check that it ran, or a test restore. A failure needs a
     * note and tells the owner and everyone who looks after backups.
     */
    public function check(Request $request, BackupJob $backupJob): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($backupJob->mayBeCheckedBy($me), 403);

        $data = $request->validateWithBag('check', [
            'checked_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subMonth()->toDateString()],
            'kind' => ['required', Rule::in(array_keys(BackupCheck::KINDS))],
            'result' => ['required', Rule::in(array_keys(BackupCheck::RESULTS))],
            'restore_minutes' => ['nullable', 'integer', 'min:1', 'max:10000', 'prohibited_unless:kind,restore'],
            'notes' => ['nullable', 'string', 'max:1000', 'required_if:result,failed'],
        ], [
            'checked_on.before_or_equal' => 'That date hasn’t come yet.',
            'restore_minutes.prohibited_unless' => 'Only a test restore has a restore time.',
            'notes.required_if' => 'Say what failed and what’s being done about it.',
        ]);

        $check = $backupJob->checks()->create([...$data, 'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null, 'checked_by_id' => $me->id]);
        $backupJob->load(['latestBackupCheck', 'latestRestoreTest']);

        if ($check->result === 'failed') {
            $recipients = User::with(['tags', 'department.tags'])->get()
                ->filter(fn (User $user): bool => $user->id !== $me->id && ($user->id === $backupJob->owner_id || $user->hasPermission('backups.edit')))->values();
            Notification::send($recipients, new DueDateReminder(
                ($check->kind === 'restore' ? 'Test restore failed: ' : 'Backup failed: ').$backupJob->name,
                $check->notes.' Recorded by '.$me->name.'.',
                route('backups.show', $backupJob),
            ));
        }

        $next = $check->kind === 'restore' ? 'Next test restore due by '.$backupJob->restoreTestDueOn()->format('j M Y').'.' : 'Next check due by '.$backupJob->checkDueOn()->format('j M Y').'.';

        return redirect()->route('backups.show', $backupJob)->with('status', ($check->result === 'failed' ? 'Failure recorded; the people who look after backups have been told. ' : 'Recorded. ').$next);
    }

    public function retire(BackupJob $backupJob): RedirectResponse
    {
        $changed = BackupJob::whereKey($backupJob->id)->where('status', 'active')->update(['status' => 'retired', 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'It has already been retired; reload the page.');

        return redirect()->route('backups.show', $backupJob)->with('status', 'Retired. It won’t be flagged any more.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, string $bag = 'default'): array
    {
        $data = $request->validateWithBag($bag, [
            'name' => ['required', 'string', 'max:100'],
            'covers' => ['required', 'string', 'max:300'],
            'destination' => ['required', 'string', 'max:150'],
            'frequency' => ['required', Rule::in(array_keys(BackupJob::FREQUENCIES))],
            'offsite' => ['nullable', 'boolean'],
            'restore_test_every_months' => ['required', 'integer', 'min:1', 'max:24'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ], [
            'name.required' => 'Name it, e.g. “WMS database”.',
            'covers.required' => 'Say what it backs up.',
            'destination.required' => 'Say where the backups go.',
        ]);

        return [...$data, 'offsite' => (bool) ($data['offsite'] ?? false)];
    }
}
