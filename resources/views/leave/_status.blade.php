{{-- A leave request's status as a coloured pill. --}}
<span @class(['pill', 'status-waiting' => $leave->status === 'pending', 'status-resolved' => $leave->status === 'approved', 'pill-fail' => $leave->status === 'declined', 'status-closed' => $leave->status === 'cancelled'])>{{ $leave->statusLabel() }}</span>
