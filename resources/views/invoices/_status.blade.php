{{-- An invoice's status as a coloured pill. --}}
<span @class(['pill', 'status-waiting' => $invoice->status === 'received', 'status-in_progress' => $invoice->status === 'approved', 'pill-fail' => $invoice->status === 'disputed', 'status-resolved' => $invoice->status === 'paid'])>{{ $invoice->statusLabel() }}</span>
