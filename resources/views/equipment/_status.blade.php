{{-- A piece of equipment's status as a coloured pill. --}}
<span @class(['pill', 'status-resolved' => $equipment->status === 'in_use', 'status-waiting' => $equipment->status === 'in_store', 'pill-fail' => $equipment->status === 'in_repair', 'status-closed' => $equipment->status === 'retired'])>{{ $equipment->statusLabel() }}</span>
