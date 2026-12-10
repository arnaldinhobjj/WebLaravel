@props(['type', 'id', 'files' => collect(), 'canAdd' => false])

{{--
    The report files of one examination row: links to them, a remove button
    for people who may delete each, and, for people who can edit the
    register, a small form to add one that arrives later.
    Usage: <x-exam-reports type="lifting_examination" :id="$exam->id" :files="$reports[(string) $exam->id] ?? collect()" :can-add="$canEdit" />
--}}
@foreach ($files as $file)
    <div class="exam-report">
        <a href="{{ route('files.preview', $file) }}" class="small">{{ $file->name }}</a>
        @if (\App\Support\Attachables::canDelete(auth()->user(), $file))
            <form method="POST" action="{{ route('files.destroy', $file) }}" data-confirm="Remove “{{ $file->name }}”?">
                @csrf @method('DELETE')
                <button type="submit" class="link-btn danger small">Remove</button>
            </form>
        @endif
    </div>
@endforeach
@if ($canAdd)
    <details class="exam-report-add">
        <summary class="link-btn small">Add report</summary>
        <form method="POST" action="{{ route('attachments.store', [$type, $id]) }}" enctype="multipart/form-data">
            @csrf
            <input type="file" name="files[]" required aria-label="Report file">
            <button type="submit" class="btn btn-sm">Attach</button>
        </form>
    </details>
@endif
