@extends('layouts.app')

@section('title', 'Edit visit')

@section('content')
    <p><a href="{{ route('visitors.index', ['view' => 'all']) }}" class="back-link"><x-icon name="arrow-left" :size="14" /> Visitors</a></p>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $visitor->name }}</h2>
            <p class="page-sub">@include('visitors._status')</p>
        </div>
    </div>

    <form method="POST" action="{{ route('visitors.update', $visitor) }}" class="narrow-form">
        @csrf
        @method('PUT')
        <div class="card">
            @include('visitors._fields')
        </div>
        <div class="form-actions">
            <a href="{{ route('visitors.index', ['view' => 'all']) }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
@endsection
