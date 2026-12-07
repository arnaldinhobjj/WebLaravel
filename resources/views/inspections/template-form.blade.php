@extends('layouts.app')

@section('title', "Edit {$template->name}")

@section('content')
    <a href="{{ route('inspections.templates') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Checklists</a>
    <h2 class="section-title">Edit checklist</h2>

    <form method="POST" action="{{ route('inspections.templates.update', $template) }}" class="card narrow-form">
        @csrf
        @method('PUT')
        @include('inspections._template-fields')
        <p class="muted">Inspections already started keep the items they had.</p>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save</button>
            <a href="{{ route('inspections.templates') }}" class="btn">Cancel</a>
        </div>
    </form>
@endsection
