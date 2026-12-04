{{-- A contract's state as a pill: ended, needs a decision, or running. --}}
<span @class(['pill', 'status-closed' => $contract->hasEnded(), 'pill-fail' => ! $contract->hasEnded() && $contract->needsDecision(), 'status-resolved' => ! $contract->hasEnded() && ! $contract->needsDecision()])>{{ $contract->stateLabel() }}</span>
