<span @class([
    'pill',
    'status-in_progress' => $permit->isActive(),
    'pill-fail' => $permit->isOverrun() || $permit->status === 'rejected',
    'status-waiting' => $permit->status === 'requested',
    'status-open' => $permit->status === 'approved' && ! $permit->isActive() && ! $permit->isOverrun(),
    'status-closed' => in_array($permit->status, ['closed', 'cancelled'], true),
])>{{ $permit->statusLabel() }}</span>
