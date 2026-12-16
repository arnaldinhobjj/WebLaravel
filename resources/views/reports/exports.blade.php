@extends('layouts.app')

@section('title', 'Exports')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Exports <x-icon name="download" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Every export you may download, in one place, as CSV, Excel or PDF. These take everything; to export part of a list, filter it on its page and use its <strong>Export</strong> links.</p>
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
                        <td class="num"><x-export-links :url="route($export['route'], $export['params'])" label="Download" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
