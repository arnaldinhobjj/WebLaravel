<span @class(['pill', 'pill-fail' => $severity === 'red', 'pill-pass' => $severity === 'green'])>{{ \App\Models\RackingDamage::SEVERITIES[$severity]['label'] ?? $severity }}</span>
