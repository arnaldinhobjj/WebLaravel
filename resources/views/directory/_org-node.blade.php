<li>
    <span @class(['org-node', 'is-focus' => $focus?->id === $node['person']->id])>
        <a href="{{ route('directory.show', $node['person']) }}"><strong>{{ $node['person']->name }}</strong></a>
        @if ($node['person']->job_title) <span class="muted small">{{ $node['person']->job_title }}</span> @endif
        @if ($node['size'] > 0)
            <a href="{{ route('directory.org-chart', ['person' => $node['person']->username]) }}" class="muted small">{{ $node['size'] }} in their team</a>
        @endif
    </span>
    @if ($node['reports'] !== [])
        <ul class="org-tree">
            @foreach ($node['reports'] as $report)
                @include('directory._org-node', ['node' => $report])
            @endforeach
        </ul>
    @endif
</li>
