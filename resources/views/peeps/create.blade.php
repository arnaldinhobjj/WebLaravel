@extends('layouts.app')

@section('title', 'Evacuation plan for '.$person->name)

@section('content')
    <a href="{{ route('peeps.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Evacuation plans</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Evacuation plan for {{ $person->name }}</h2>
            <p class="page-sub">Write it with them. They agree it once it is saved.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('peeps.store') }}" class="card ticket-form">
        @csrf
        <input type="hidden" name="user_id" value="{{ $person->id }}">
        @include('peeps._fields')
        <button type="submit" class="btn btn-primary">Save plan</button>
    </form>
@endsection
