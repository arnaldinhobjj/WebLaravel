@extends('layouts.app')

@section('title', "Import {$import['label']}")

@section('content')
    <a href="{{ route($import['back']) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Back</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Import {{ Str::lower($import['label']) }} from a spreadsheet</h2>
            <p class="page-sub">Save the spreadsheet as CSV with the column names on the first line, then upload it. Every row is checked first: if any row has a problem, nothing is added, so you can fix the file and try again. Up to {{ number_format(\App\Services\CsvImports::MAX_ROWS) }} rows at a time.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('imports.template', $kind) }}" class="btn"><x-icon name="download" :size="16" /> Download a template</a>
        </div>
    </div>

    @if (session('import_problems'))
        <div class="card import-problems" role="alert">
            <h3 class="sub-title">Rows to fix</h3>
            <ul class="plain-list">
                @foreach (session('import_problems') as $line => $problems)
                    <li><strong>Line {{ $line }}:</strong> {{ implode(' ', $problems) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('imports.store', $kind) }}" enctype="multipart/form-data" class="card narrow-form">
        @csrf
        <label class="field">
            <span>CSV file</span>
            <input type="file" name="file" accept=".csv,text/csv" required @error('file') aria-invalid="true" @enderror>
            @error('file') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <label class="check"><input type="checkbox" name="check_only" value="1" @checked(old('check_only', true))> Only check the file, don’t add anything yet</label>
        @if ($mayUpdate)
            <label class="check">
                <input type="checkbox" name="update_existing" value="1" @checked(old('update_existing'))>
                {{ $kind === 'people'
                    ? 'Update people already here, found by email, instead of refusing the row. Empty cells leave a value as it is; tags and departments aren’t changed.'
                    : 'Update equipment already here, found by asset tag, instead of refusing the row. Empty cells leave a value as it is.' }}
            </label>
        @endif
        @if ($kind === 'people')
            <label class="check"><input type="checkbox" name="invite" value="1" @checked(old('invite'))> Email each person added an invite to choose a password</label>
        @endif
        <div class="form-actions"><button type="submit" class="btn btn-primary">Upload</button></div>
    </form>

    <h3 class="sub-title">Columns</h3>
    <div class="card table-scroll">
        <table class="access-table">
            <thead><tr><th>Column</th><th>Needed</th><th>What goes in it</th></tr></thead>
            <tbody>
                @foreach ($import['columns'] as $name => $column)
                    <tr><td><code>{{ $name }}</code></td><td>{{ $column['required'] ? 'Yes' : 'No' }}</td><td>{{ $column['help'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
