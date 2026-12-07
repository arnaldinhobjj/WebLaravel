{{-- Corrective actions on an incident or risk page: the list, ticking off, and adding one. --}}
<h3 class="sub-title" id="actions">Corrective actions</h3>
@if ($actions->isEmpty())
    <p class="muted">None yet.</p>
@else
    <ul class="card plain-list action-list">
        @foreach ($actions as $action)
            <li @class(['is-done' => $action->done_at])>
                <div>
                    <strong>{{ $action->title }}</strong>
                    <span class="muted">· {{ $action->owner?->name ?? 'Nobody' }}</span>
                    @if ($action->done_at)
                        <span class="pill status-resolved">Done {{ $action->done_at->format('j M Y') }}</span>
                        <p class="muted">{{ $action->done_note }} — {{ $action->doneBy?->name ?? 'someone' }}</p>
                    @else
                        <span @class(['due-badge', 'is-overdue' => $action->isOverdue()])>{{ $action->isOverdue() ? 'Overdue' : 'Due' }} {{ $action->due_on->format('j M Y') }}</span>
                    @endif
                </div>
                <div class="action-buttons">
                    @if ($action->canBeCompletedBy($me))
                        @include('corrective-actions._done-form')
                    @endif
                    @if ($canManage)
                        <form method="POST" action="{{ route('corrective-actions.destroy', $action) }}" data-confirm="Remove this action?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-btn danger">Remove</button>
                        </form>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif
@if ($canManage)
    <form method="POST" action="{{ $storeUrl }}" class="card">
        @csrf
        <div class="field-row action-add-row">
            <label class="field">
                <span>Action</span>
                <input type="text" name="title" maxlength="200" required value="{{ old('title') }}" placeholder="What needs doing" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Owner</span>
                <select name="owner_id" required>
                    <option value="">Choose…</option>
                    @foreach ($people as $person)
                        <option value="{{ $person->id }}" @selected((string) old('owner_id') === (string) $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
                @error('owner_id') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Due</span>
                <input type="date" name="due_on" required value="{{ old('due_on', today()->addWeeks(2)->toDateString()) }}" @error('due_on') aria-invalid="true" @enderror>
                @error('due_on') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <button type="submit" class="btn"><x-icon name="plus" :size="16" /> Add action</button>
    </form>
@endif
