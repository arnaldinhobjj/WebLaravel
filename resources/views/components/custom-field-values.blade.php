@props(['area', 'record'])
{{-- What was filled in for this record's custom fields, if anything. --}}
@php($filledIn = \App\Support\CustomFields::filledIn($area, $record))
@if ($filledIn !== [])
    <div class="card custom-field-values">
        <h3 class="sub-title">More details</h3>
        <dl class="profile-facts">
            @foreach ($filledIn as $item)
                <dt>{{ $item['label'] }}</dt><dd>{{ $item['value'] }}</dd>
            @endforeach
        </dl>
    </div>
@endif
