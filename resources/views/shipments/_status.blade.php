{{-- A shipment's status as a coloured pill. --}}
<span @class(['pill', 'status-open' => $shipment->status === 'booked', 'status-in_progress' => $shipment->status === 'in_transit', 'status-resolved' => $shipment->status === 'arrived', 'status-closed' => $shipment->status === 'cancelled'])>{{ $shipment->statusLabel() }}</span>
