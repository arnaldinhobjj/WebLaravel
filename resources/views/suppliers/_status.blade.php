{{-- A supplier's status as a coloured pill. --}}
<span @class(['pill', 'pill-pass' => $supplier->status === 'approved', 'status-waiting' => $supplier->status === 'on_hold', 'pill-fail' => $supplier->status === 'blocked'])>{{ $supplier->statusLabel() }}</span>
