@extends('layouts.app')

@section('title', 'Exports')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Exports <x-icon name="download" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Every CSV you may download, in one place. These take everything; to export part of a list, filter it on its page and use its <strong>Export CSV</strong> button.</p>
        </div>
    </div>

    <div class="card table-scroll">
        <table class="access-table">
            <thead><tr><th>Export</th><th>What’s in it</th><th></th></tr></thead>
            <tbody>
                @foreach ($exports as $export)
                    <tr>
                        <td class="nowrap"><a href="{{ route($export['page']) }}"><strong>{{ $export['label'] }}</strong></a></td>
                        <td>{{ $export['description'] }}</td>
                        <td class="num"><a href="{{ route($export['route'], $export['params']) }}" class="btn"><x-icon name="download" :size="16" /> CSV</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
