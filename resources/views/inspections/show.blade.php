@extends('layouts.app')

@section('title', "Inspection #{$inspection->id}")

@section('content')
    <a href="{{ route('inspections.index', $inspection->isDone() ? ['tab' => 'done'] : []) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Inspections</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $inspection->title }} <span class="muted">#{{ $inspection->id }}</span></h2>
            <p class="page-sub">
                {{ $inspection->whereLabel() ?: 'No place given' }} · {{ $inspection->inspector?->name ?? 'someone' }} ·
                @if ($inspection->isDone())
                    finished {{ $inspection->completed_at->format('j M Y, H:i') }}
                @else
                    started {{ $inspection->created_at->format('j M Y, H:i') }}, <strong>not finished</strong>
                @endif
            </p>
        </div>
        @can('inspections.delete')
            <div class="page-head-actions">
                <form method="POST" action="{{ route('inspections.destroy', $inspection) }}" data-confirm="Delete this inspection and its answers?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-ghost-danger">Delete</button>
                </form>
            </div>
        @endcan
    </div>

    @if ($canAnswer)
        <form method="POST" action="{{ route('inspections.update', $inspection) }}" id="answers" data-offline-form="{{ $inspection->template?->name ?? 'Inspection' }} answers">
            @csrf
            @method('PUT')
    @endif

    @php $itemsById = $inspection->items->keyBy('id'); $number = 0; @endphp
    <ol class="card plain-list inspection-items">
        @foreach ($inspection->items as $item)
            @continue(! $canAnswer && ! $item->isAsked($itemsById))
            <li id="item-{{ $item->id }}" @class(['is-failed' => $item->failed(), 'is-follow-up' => $item->isFollowUp()])
                @if ($item->isFollowUp()) data-follow-up-of="{{ $item->parent_id }}" data-show-when="{{ $item->show_when }}" @if (! $item->isAsked($itemsById)) hidden @endif @endif>
                <div class="inspection-question">
                    @if ($item->isFollowUp())
                        <span class="muted" aria-hidden="true">↳</span> <span class="sr-only">Follow-up:</span>
                    @else
                        <span class="muted">{{ ++$number }}.</span>
                    @endif
                    {{ $item->question }}
                </div>
                @if ($canAnswer)
                    <div class="inspection-answer">
                        <div class="segmented" role="radiogroup" aria-label="Result for: {{ Str::limit($item->question, 80) }}">
                            @foreach (\App\Models\InspectionItem::RESULTS as $value => $label)
                                <label @class(['segment', "segment-{$value}"])>
                                    <input type="radio" name="items[{{ $item->id }}][result]" value="{{ $value }}" @checked(old("items.{$item->id}.result", $item->result) === $value)>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <input type="text" name="items[{{ $item->id }}][note]" maxlength="200" value="{{ old("items.{$item->id}.note", $item->note) }}" placeholder="Note" aria-label="Note for: {{ Str::limit($item->question, 80) }}">
                    </div>
                    @error("items.{$item->id}.result") <p class="field-error">{{ $message }}</p> @enderror
                    @error("items.{$item->id}.note") <p class="field-error">{{ $message }}</p> @enderror
                @else
                    <div class="inspection-answer">
                        @if ($item->result === null)
                            <span class="muted">Not answered</span>
                        @else
                            <span @class(['pill', 'status-resolved' => $item->result === 'pass', 'pill-fail' => $item->failed(), 'status-closed' => $item->result === 'na'])>{{ \App\Models\InspectionItem::RESULTS[$item->result] }}</span>
                        @endif
                        @if ($item->note) <span class="muted">{{ $item->note }}</span> @endif
                    </div>
                @endif

                @if ($item->failed() && ($item->correctiveActions->isNotEmpty() || $canRaise))
                    <div class="inspection-actions">
                        @foreach ($item->correctiveActions as $action)
                            <p>
                                <x-icon name="wrench" :size="14" /> {{ $action->title }} <span class="muted">· {{ $action->owner?->name ?? 'Nobody' }}</span>
                                @if ($action->done_at)
                                    <span class="pill status-resolved">Done {{ $action->done_at->format('j M') }}</span>
                                @else
                                    <span @class(['due-badge', 'is-overdue' => $action->isOverdue()])>{{ $action->isOverdue() ? 'Overdue' : 'Due' }} {{ $action->due_on->format('j M Y') }}</span>
                                @endif
                            </p>
                        @endforeach
                        @if ($canRaise && $inspection->isDone())
                            <details>
                                <summary class="link-btn small">{{ $item->correctiveActions->isEmpty() ? 'Raise an action' : 'Raise another action' }}</summary>
                                <form method="POST" action="{{ route('inspections.items.actions.store', $item) }}" class="field-row action-add-row">
                                    @csrf
                                    <label class="field">
                                        <span>Action</span>
                                        <input type="text" name="title" maxlength="200" required value="{{ \Illuminate\Support\Str::limit('Fix: '.$item->question, 200, '') }}">
                                    </label>
                                    <label class="field">
                                        <span>Owner</span>
                                        <select name="owner_id" required>
                                            <option value="">Choose…</option>
                                            @foreach ($people as $person)
                                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="field">
                                        <span>Due</span>
                                        <input type="date" name="due_on" required min="{{ today()->toDateString() }}" value="{{ today()->addWeek()->toDateString() }}">
                                    </label>
                                    <button type="submit" class="btn btn-sm btn-primary"><x-icon name="plus" :size="14" /> Add</button>
                                </form>
                            </details>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
    @error('title') <p class="field-error">{{ $message }}</p> @enderror
    @error('due_on') <p class="field-error">{{ $message }}</p> @enderror

    @if ($canAnswer)
            <label class="field">
                <span>Overall notes <small>(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $inspection->notes) }}</textarea>
            </label>
            <div class="form-actions">
                <button type="submit" class="btn">Save for later</button>
                <button type="submit" name="finish" value="1" class="btn btn-primary"><x-icon name="check" :size="16" /> Save and finish</button>
            </div>
        </form>
    @elseif ($inspection->notes)
        <h3 class="sub-title">Notes</h3>
        <p class="card padded-list">{!! nl2br(e($inspection->notes)) !!}</p>
    @endif
@endsection
