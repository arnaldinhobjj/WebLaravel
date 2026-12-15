<?php

namespace App\Console\Commands\Reminders;

use App\Models\Audit;
use App\Models\AuditFinding;
use App\Models\CardTransaction;
use App\Models\Complaint;
use App\Models\ContinuityPlan;
use App\Models\Contract;
use App\Models\DataBreach;
use App\Models\DataRequest;
use App\Models\Gift;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\InterestConfirmation;
use App\Models\InterestDeclaration;
use App\Models\Invoice;
use App\Models\LegalRequirement;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\RetentionRule;
use App\Models\SoftwareSubscription;
use App\Models\SupplierCertificate;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Models\WhistleblowingReport;
use App\Notifications\DueDateReminder;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The daily reminders for purchasing and governance: contract notice dates, supplier certificates, supplies requests, supplier invoices, and the finance and governance registers.
 * Used by the reminders:send command, whose constants and helpers they use.
 */
trait RemindsAboutPurchasingAndGovernance
{
    private function remindContractOwners(): int
    {
        $sent = 0;
        foreach (Contract::with(['owner', 'supplier'])->whereNotNull('owner_id')->get() as $contract) {
            $noticeBy = $contract->hasEnded() ? null : $contract->noticeBy();
            $milestone = $noticeBy === null ? null : $this->milestone($noticeBy, self::CONTRACT_MILESTONES);
            if ($milestone === null || $contract->owner === null) {
                continue;
            }

            $title = $milestone === 0
                ? "Today is the last day to give notice on {$contract->title}"
                : "Give notice on {$contract->title} by {$noticeBy->format('j M Y')} if you want it to end";
            $sent += $this->sendOnce(
                "contract:{$contract->id}:{$noticeBy->toDateString()}:{$milestone}",
                collect([$contract->owner]),
                new DueDateReminder($title, collect([$contract->supplier?->name, $contract->stateLabel()])->filter()->implode(' · '), route('contracts.show', $contract, false)),
            );
        }

        return $sent;
    }

    private function remindAboutSupplierCertificates(): int
    {
        $managers = null;
        $sent = 0;
        $ending = SupplierCertificate::with('supplier')
            ->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(max(self::SUPPLIER_CERTIFICATE_MILESTONES)))->get();

        foreach ($ending as $certificate) {
            $milestone = $this->milestone($certificate->expires_on, self::SUPPLIER_CERTIFICATE_MILESTONES);
            if ($milestone === null || $certificate->supplier === null) {
                continue;
            }

            $managers ??= $this->peopleWhoCan('suppliers.edit');
            $sent += $this->sendOnce(
                "supplier-certificate:{$certificate->id}:{$certificate->expires_on->toDateString()}:{$milestone}",
                $managers,
                new DueDateReminder(
                    "{$certificate->supplier->name}’s {$certificate->typeLabel()} runs out {$certificate->expires_on->format('j M Y')}",
                    'Ask them for the renewed certificate.',
                    route('suppliers.show', $certificate->supplier_id, false).'#certificates',
                ),
            );
        }

        return $sent;
    }

    /**
     * Stores are told about supplies requests that have waited too long; a
     * new reminder only goes out when the list of waiting requests changes.
     */
    private function remindAboutWaitingSupplies(): int
    {
        $waiting = SupplyRequest::waiting()->where('created_at', '<', now()->subDays(SupplyRequest::WAITING_DAYS))->oldest()->get();
        if ($waiting->isEmpty()) {
            return 0;
        }

        $count = $waiting->count();
        $oldest = $waiting->first();

        return $this->sendOnce(
            'supplies-waiting:'.$waiting->pluck('id')->sort()->implode(','),
            $this->peopleWhoCan('supplies.edit'),
            new DueDateReminder("{$count} supplies ".str('request')->plural($count).' waiting more than '.SupplyRequest::WAITING_DAYS.' days', "The oldest is {$oldest->quantity} × {$oldest->item}, asked {$oldest->created_at->format('j M')}.", route('supplies.index', ['tab' => 'waiting'], false)),
        );
    }

    /**
     * Unpaid supplier invoices coming due: three days before, on the day,
     * and the day after if still unpaid. One waiting for approval goes to the
     * approvers other than whoever logged it; one approved goes to whoever
     * pays invoices. Disputed invoices wait on the supplier, so are left out.
     */
    private function remindAboutSupplierInvoices(): int
    {
        $sent = 0;
        $approvers = null;
        $payers = null;
        $invoices = Invoice::with('supplier')->whereIn('status', ['received', 'approved'])
            ->whereDate('due_on', '>=', today()->subDays(self::INVOICE_OVERDUE_DAYS))->whereDate('due_on', '<=', today()->addDays(max(self::INVOICE_MILESTONES)))->get();

        foreach ($invoices as $invoice) {
            $overdue = $invoice->due_on->lt(today());
            $milestone = $overdue ? 'overdue' : $this->milestone($invoice->due_on, self::INVOICE_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $toApprove = $invoice->status === 'received';
            $recipients = $toApprove
                ? ($approvers ??= $this->peopleWhoCan('invoices.approve'))->reject(fn (User $approver): bool => $approver->id === $invoice->logged_by_id)->values()
                : ($payers ??= $this->peopleWhoCan('invoices.edit'));
            $what = "invoice {$invoice->number}".($invoice->supplier !== null ? " from {$invoice->supplier->name}" : '');
            $title = match (true) {
                $overdue => 'Overdue since '.$invoice->due_on->format('j M').": {$what}",
                $milestone === 0 => "Due today: {$what}",
                default => 'Due '.$invoice->due_on->format('j M').": {$what}",
            };
            $sent += $this->sendOnce(
                "invoice:{$invoice->id}:{$invoice->due_on->toDateString()}:{$milestone}",
                $recipients,
                new DueDateReminder(ucfirst($title), PurchaseOrder::money($invoice->amount_cents).' · '.($toApprove ? 'approve it so it can be paid.' : 'approved, waiting to be paid.'), route('invoices.show', $invoice, false)),
            );
        }

        return $sent;
    }

    /**
     * Purchase requests and gifts waiting too long for a decision, card
     * payments not explained, subscriptions to decide on before their notice
     * date or that seem to have lapsed, insurance renewing or ended and
     * claims to chase, declined gifts not given back, declarations of
     * interest to review, and yearly confirmations that have run out.
     */
    private function remindAboutFinanceRegisters(): int
    {
        $sent = 0;
        $money = fn (int $cents): string => PurchaseOrder::money($cents);

        $buyers = null;
        foreach (PurchaseRequest::with('requestedBy')->where('status', 'pending')->get()->filter->isWaitingTooLong() as $purchase) {
            $sent += $this->sendOnce(
                "purchase-request-waiting:{$purchase->id}",
                $buyers ??= $this->peopleWhoCan('purchase_requests.manage'),
                new DueDateReminder("{$purchase->number()} is still waiting", "{$purchase->quantity} × {$purchase->item} for ".($purchase->requestedBy?->name ?? 'someone').', asked for on '.$purchase->created_at->format('j M').'.', route('purchase-requests.show', $purchase, false)),
            );
        }

        foreach (CardTransaction::with('card.holder')->whereIn('status', ['unexplained', 'queried'])->get()->filter->isOverdue() as $line) {
            $holder = $line->card?->holder;
            if ($holder !== null) {
                $sent += $this->sendOnce(
                    "card-explain:{$line->id}:{$line->status}",
                    collect([$holder]),
                    new DueDateReminder("Explain your card payment to {$line->merchant}", $line->amount().' on '.$line->spent_on->format('j M').($line->status === 'queried' ? ', queried by finance.' : '.'), route('company-cards.lines.show', $line, false)),
                );
            }
        }

        $subscriptionKeepers = null;
        foreach (SoftwareSubscription::with('owner')->where('status', 'active')->get() as $subscription) {
            $decideBy = $subscription->auto_renews ? $subscription->noticeBy() : $subscription->renews_on;
            [$key, $title, $detail] = match (true) {
                $subscription->isLapsed() => [
                    "subscription-lapsed:{$subscription->id}:{$subscription->renews_on->toDateString()}", "Did {$subscription->name} renew?",
                    'It was due to renew on '.$subscription->renews_on->format('j M').'. Mark it renewed or cancelled.',
                ],
                $decideBy->betweenIncluded(today(), today()->addDays(14)) => [
                    "subscription-decide:{$subscription->id}:{$subscription->renews_on->toDateString()}", "Keep {$subscription->name}?",
                    ($subscription->auto_renews ? 'It renews itself on '.$subscription->renews_on->format('j M').'; give notice by '.$decideBy->format('j M').' to stop it.' : 'It runs out on '.$subscription->renews_on->format('j M').'.')
                        .' '.$money($subscription->annualCents()).' a year'.($subscription->isUnderused() ? ", and only {$subscription->seats_used} of {$subscription->seats_total} licences are used." : '.'),
                ],
                default => [null, null, null],
            };
            if ($key !== null) {
                $subscriptionKeepers ??= $this->peopleWhoCan('subscriptions.edit');
                $sent += $this->sendOnce($key, $subscriptionKeepers->concat([$subscription->owner])->filter()->unique('id')->values(), new DueDateReminder($title, $detail, route('subscriptions.edit', $subscription, false)));
            }
        }

        $insurers = null;
        foreach (InsurancePolicy::with('owner')->whereDate('ends_on', '>=', today()->subDays(30))->whereDate('ends_on', '<=', today()->addDays(InsurancePolicy::RENEWING_DAYS))->get() as $policy) {
            $point = $policy->isExpired() ? null : $this->milestone($policy->ends_on, [InsurancePolicy::RENEWING_DAYS, 14]);
            [$key, $title, $detail] = match (true) {
                $policy->isExpired() => ["insurance-ended:{$policy->id}:{$policy->ends_on->toDateString()}", "{$policy->label()} has ended", 'Policy '.$policy->policy_number.' ended on '.$policy->ends_on->format('j M').'. Record the renewal, or the cover that replaced it.'],
                $point !== null => ["insurance-renewal:{$policy->id}:{$policy->ends_on->toDateString()}:{$point}", "{$policy->label()} renews on ".$policy->ends_on->format('j M'), 'Policy '.$policy->policy_number.', '.$money($policy->premium_cents).' last year. Get the renewal terms in.'],
                default => [null, null, null],
            };
            if ($key !== null) {
                $insurers ??= $this->peopleWhoCan('insurance.edit');
                $sent += $this->sendOnce($key, $insurers->concat([$policy->owner])->filter()->unique('id')->values(), new DueDateReminder($title, $detail, route('insurance.show', $policy, false)));
            }
        }

        foreach (InsuranceClaim::with(['policy.owner', 'recordedBy'])->whereIn('status', InsuranceClaim::OPEN_STATUSES)->get()->filter->needsChasing() as $claim) {
            $insurers ??= $this->peopleWhoCan('insurance.edit');
            $sent += $this->sendOnce(
                "insurance-claim-chase:{$claim->id}:{$claim->status}",
                $insurers->concat([$claim->policy?->owner, $claim->recordedBy])->filter()->unique('id')->values(),
                new DueDateReminder(
                    $claim->status === 'open' ? 'Submit the claim to '.($claim->policy?->insurer ?? 'the insurer') : 'Chase '.($claim->policy?->insurer ?? 'the insurer').' about claim '.($claim->claim_reference ?? '#'.$claim->id),
                    Str::limit($claim->description, 80).($claim->status === 'open' ? ' Happened on '.$claim->incident_on->format('j M').'.' : ' Submitted on '.$claim->submitted_on->format('j M').'.'),
                    route('insurance.show', $claim->insurance_policy_id, false),
                ),
            );
        }

        $giftDeciders = null;
        foreach (Gift::with('user')->whereIn('status', ['pending', 'declined'])->get() as $gift) {
            if ($gift->isPending() && $gift->created_at->lt(today()->subWeekdays(3))) {
                $giftDeciders ??= $this->peopleWhoCan('gifts.manage');
                $sent += $this->sendOnce(
                    "gift-waiting:{$gift->id}",
                    $giftDeciders->reject(fn (User $user): bool => $user->id === $gift->user_id)->values(),
                    new DueDateReminder("Decide on {$gift->user?->name}’s ".mb_strtolower($gift->kindLabel()), $gift->title().', '.$money($gift->value_cents).', declared on '.$gift->created_at->format('j M').'.', route('gifts.show', $gift, false)),
                );
            } elseif ($gift->isGiveBackOverdue() && $gift->user !== null) {
                $sent += $this->sendOnce(
                    "gift-give-back:{$gift->id}",
                    collect([$gift->user]),
                    new DueDateReminder('Give back the '.mb_strtolower($gift->kindLabel())." from {$gift->counterparty}", 'It was declined on '.$gift->decided_at->format('j M').'. Mark the day you gave it back.', route('gifts.show', $gift, false)),
                );
            }
        }

        $reviewers = null;
        foreach (InterestDeclaration::with('user')->whereNull('reviewed_at')->current()->where('created_at', '<', today()->subWeekdays(5))->get() as $declaration) {
            $reviewers ??= $this->peopleWhoCan('interests.manage');
            $sent += $this->sendOnce(
                "interest-review:{$declaration->id}",
                $reviewers->reject(fn (User $user): bool => $user->id === $declaration->user_id)->values(),
                new DueDateReminder("Review {$declaration->user?->name}’s declaration of interest", "{$declaration->kindLabel()}: {$declaration->party}, declared on ".$declaration->created_at->format('j M').'.', route('interests.index', ['tab' => 'review'], false)),
            );
        }

        // A yearly nudge for people whose confirmation has run out, and for
        // anyone with a current declaration who has never confirmed.
        $last = InterestConfirmation::query()->selectRaw('user_id, max(confirmed_on) as last_on')->groupBy('user_id')->pluck('last_on', 'user_id');
        $declared = InterestDeclaration::current()->distinct()->pluck('user_id')->filter();
        $since = today()->subDays(InterestDeclaration::CONFIRM_EVERY_DAYS)->toDateString();
        foreach (User::whereIn('id', $last->keys()->merge($declared)->unique()->values())->get() as $person) {
            $lastOn = $last->get($person->id) === null ? null : substr((string) $last->get($person->id), 0, 10);
            if ($lastOn !== null && $lastOn > $since) {
                continue;
            }
            $sent += $this->sendOnce(
                "interest-confirm:{$person->id}:".($lastOn ?? 'never'),
                collect([$person]),
                new DueDateReminder('Confirm your declarations of interest', $lastOn === null ? 'Please confirm that what you’ve declared is up to date.' : 'You last confirmed on '.Carbon::parse($lastOn)->format('j M Y').'; it’s needed once a year.', route('interests.index', ['tab' => 'mine'], false)),
            );
        }

        return $sent;
    }

    /**
     * Data requests and breach deadlines, retention reviews and disposals,
     * whistleblowing and complaint deadlines, audits and their findings,
     * legal evaluations and continuity tests. Whistleblowing bells only go
     * to those who handle concerns, never to whoever raised it, and carry
     * nothing but the reference.
     */
    private function remindAboutGovernanceRegisters(): int
    {
        $sent = 0;
        $everyoneWho = [];
        $peopleWho = function (string $permission) use (&$everyoneWho): Collection {
            return $everyoneWho[$permission] ??= $this->peopleWhoCan($permission);
        };
        $ownerOr = fn (?User $owner, string $permission): Collection => $owner !== null ? collect([$owner]) : $peopleWho($permission);
        // A stage for a date: 'late' once it has passed, else the reminder point it has reached.
        $stage = fn (CarbonInterface $due, array $points): string|int|null => $due->copy()->startOfDay()->lt(today()) ? 'late' : $this->milestone($due, $points);

        foreach (DataRequest::with('assignedTo')->where('status', 'open')->get() as $request) {
            $due = $request->dueOn();
            $point = $due === null ? null : $stage($due, [7, 0]);
            if ($point === null) {
                continue;
            }
            $sent += $this->sendOnce(
                "data-request-due:{$request->id}:{$due->toDateString()}:{$point}",
                $point === 'late' ? $peopleWho('data_requests.edit')->concat([$request->assignedTo])->filter()->unique('id')->values() : $ownerOr($request->assignedTo, 'data_requests.edit'),
                new DueDateReminder(
                    $point === 'late' ? "{$request->reference()} is overdue" : "Answer {$request->reference()} by ".$due->format('j M'),
                    $request->kindLabel().' from '.$request->requester_name.($point === 'late' ? ', due on '.$due->format('j M').'.' : '.'),
                    route('data-requests.show', $request, false),
                ),
            );
        }

        foreach (DataBreach::with('handledBy')->where('status', 'open')->whereNull('reported_at')->get()->filter->mayNeedReporting() as $breach) {
            $late = $breach->reportBy()->isPast();
            if (! $late && $breach->reportBy()->gt(now()->addDay())) {
                continue;
            }
            $sent += $this->sendOnce(
                'data-breach-report:'.$breach->id.':'.($late ? 'late' : 'soon'),
                $peopleWho('breaches.manage')->concat([$breach->handledBy])->filter()->unique('id')->values(),
                new DueDateReminder(
                    ($breach->risk === null ? "Assess {$breach->reference()}" : "Report {$breach->reference()} to the regulator").($late ? ': the 72 hours are up' : ' by '.$breach->reportBy()->format('j M H:i')),
                    $breach->title.'. Found '.$breach->discovered_at->format('j M H:i').'.',
                    route('data-breaches.show', $breach, false),
                ),
            );
        }

        foreach (RetentionRule::with(['owner', 'lastDisposal'])->get() as $rule) {
            $kept = $rule->keepLabel().(filled($rule->from_event) ? ' from '.$rule->from_event : '');
            if ($rule->isReviewDue()) {
                $sent += $this->sendOnce(
                    "retention-review:{$rule->id}:{$rule->reviewDueOn()->toDateString()}",
                    $ownerOr($rule->owner, 'retention.edit'),
                    new DueDateReminder("Review the retention rule for {$rule->record}", 'Keep '.$kept.'. Check it still holds and mark it reviewed.', route('retention.show', $rule, false)),
                );
            }
            if ($rule->isDisposalDue()) {
                $sent += $this->sendOnce(
                    "retention-dispose:{$rule->id}:{$rule->nextDisposalOn()->toDateString()}",
                    $ownerOr($rule->owner, 'retention.edit'),
                    new DueDateReminder("Time to dispose of old {$rule->record}", 'Anything older than '.$kept.': '.mb_strtolower($rule->disposalLabel()).'. Record it once done.', route('retention.show', $rule, false)),
                );
            }
        }

        foreach (WhistleblowingReport::with('handler')->where('status', '!=', 'closed')->get() as $report) {
            $handlers = ($report->handler !== null ? collect([$report->handler]) : $peopleWho('whistleblowing.manage'))
                ->reject(fn (User $user): bool => $report->reporter_id !== null && $user->id === $report->reporter_id)->values();
            if ($report->acknowledged_at === null) {
                $point = $stage($report->acknowledgeBy(), [2]);
                if ($point !== null) {
                    $sent += $this->sendOnce(
                        "whistleblowing-acknowledge:{$report->id}:{$point}",
                        $handlers,
                        new DueDateReminder(
                            $point === 'late' ? "Concern {$report->reference} hasn’t been acknowledged" : "Acknowledge concern {$report->reference} by ".$report->acknowledgeBy()->format('j M'),
                            'Whoever raised it should hear within '.WhistleblowingReport::ACKNOWLEDGE_WITHIN_DAYS.' days that it has been received.',
                            route('whistleblowing.show', $report, false),
                        ),
                    );
                }

                continue;
            }
            $point = $stage($report->feedbackBy(), [14]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "whistleblowing-feedback:{$report->id}:{$point}",
                    $handlers,
                    new DueDateReminder(
                        $point === 'late' ? "Feedback on concern {$report->reference} is overdue" : "Give feedback on concern {$report->reference} by ".$report->feedbackBy()->format('j M'),
                        'Whoever raised it should hear what is being done within '.WhistleblowingReport::FEEDBACK_WITHIN_MONTHS.' months of it being acknowledged.',
                        route('whistleblowing.show', $report, false),
                    ),
                );
            }
        }

        foreach (Complaint::with('owner')->whereIn('status', ['open', 'escalated'])->get() as $complaint) {
            if ($complaint->isAcknowledgementLate()) {
                $sent += $this->sendOnce(
                    "complaint-acknowledge:{$complaint->id}",
                    $ownerOr($complaint->owner, 'complaints.edit'),
                    new DueDateReminder("Acknowledge {$complaint->reference()}", "{$complaint->summary}, from {$complaint->complainant}. It should have been acknowledged by ".$complaint->acknowledgeBy()->format('j M').'.', route('complaints.show', $complaint, false)),
                );
            }
            $point = $stage($complaint->respondBy(), [3, 0]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "complaint-respond:{$complaint->id}:{$complaint->respondBy()->toDateString()}:{$point}",
                    $point === 'late' ? $peopleWho('complaints.edit')->concat([$complaint->owner])->filter()->unique('id')->values() : $ownerOr($complaint->owner, 'complaints.edit'),
                    new DueDateReminder(
                        $point === 'late' ? "{$complaint->reference()} is past its response date" : "Respond to {$complaint->reference()} by ".$complaint->respondBy()->format('j M'),
                        "{$complaint->summary}, from {$complaint->complainant}.",
                        route('complaints.show', $complaint, false),
                    ),
                );
            }
        }

        foreach (Audit::with('leadAuditor')->where('status', 'planned')->whereDate('planned_on', '<=', today()->addDays(7))->get() as $audit) {
            $late = $audit->isLate();
            $sent += $this->sendOnce(
                "audit-planned:{$audit->id}:{$audit->planned_on->toDateString()}:".($late ? 'late' : 'soon'),
                $late ? $peopleWho('audits.edit')->concat([$audit->leadAuditor])->filter()->unique('id')->values() : $ownerOr($audit->leadAuditor, 'audits.edit'),
                new DueDateReminder(
                    $late ? "Record the {$audit->title} audit" : "{$audit->title} audit on ".$audit->planned_on->format('D j M'),
                    $late ? 'It was planned for '.$audit->planned_on->format('j M').'. Record what was found, or cancel it.' : 'Get the evidence together and tell the people being audited.',
                    route('audits.show', $audit, false),
                ),
            );
        }

        foreach (AuditFinding::with(['owner', 'audit'])->whereNull('closed_on')->whereNotNull('due_on')->whereDate('due_on', '<', today())->get() as $finding) {
            $sent += $this->sendOnce(
                "audit-finding-overdue:{$finding->id}:{$finding->due_on->toDateString()}",
                $ownerOr($finding->owner, 'audits.edit'),
                new DueDateReminder('Close the finding from the '.($finding->audit?->title ?? 'internal').' audit', Str::limit($finding->description, 80).' Due on '.$finding->due_on->format('j M').'.', route('audits.show', $finding->audit_id, false)),
            );
        }

        foreach (LegalRequirement::with(['owner', 'latestEvaluation'])->get() as $requirement) {
            $point = $stage($requirement->evaluationDueOn(), [14, 0]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "legal-evaluate:{$requirement->id}:{$requirement->evaluationDueOn()->toDateString()}:".($point === 'late' ? 0 : $point),
                    $ownerOr($requirement->owner, 'legal.edit'),
                    new DueDateReminder("Evaluate compliance with {$requirement->title}", $point === 14 ? 'Due by '.$requirement->evaluationDueOn()->format('j M').'.' : 'It’s due now.', route('legal.show', $requirement, false)),
                );
            }
        }

        foreach (ContinuityPlan::with(['owner', 'latestExercise'])->get() as $plan) {
            $point = $stage($plan->testDueOn(), [14, 0]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "continuity-test:{$plan->id}:{$plan->testDueOn()->toDateString()}:".($point === 'late' ? 0 : $point),
                    $ownerOr($plan->owner, 'continuity.edit'),
                    new DueDateReminder("Test the continuity plan: {$plan->title}", ($point === 14 ? 'Due by '.$plan->testDueOn()->format('j M').'.' : 'It’s due now.').' Recovery target: '.$plan->recoveryLabel().'.', route('continuity.show', $plan, false)),
                );
            }
        }

        return $sent;
    }
}
