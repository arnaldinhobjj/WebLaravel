{{-- A risk score as a pill coloured by level. --}}
@php $riskScore = $likelihood * $impact; @endphp
<span class="pill risk-{{ \App\Models\Risk::levelFor($riskScore) }}" title="Likelihood {{ $likelihood }} × impact {{ $impact }}">{{ $riskScore }} · {{ ucfirst(\App\Models\Risk::levelFor($riskScore)) }}</span>
