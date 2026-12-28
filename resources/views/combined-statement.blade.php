@extends('document-layout')
@section('styles')
h2{margin:10pt 0 4pt}
td{padding:4pt 5pt}
.message{font-size:8pt;margin-top:8pt;padding:7pt 10pt}
.part{page-break-inside:avoid;padding:8pt 0 3pt;border-top:1pt solid #d5e0dc}
.part h3{margin:0;color:#17594c;font-size:11pt}
.part p{font-size:8pt;margin:2pt 0 5pt}
.part,.intro{overflow-wrap:break-word}
.part th,.part td{text-align:right}
.part td:first-child{color:#223a37}
.part .warn{padding:5pt}
.total{background:#eff6f0;font-weight:bold}
@endsection
@section('content')
<header><span>{{ $borrower ? 'Leningnemer' : 'Geldgever' }}</span>Familiehypotheek</header>
<h1>{{ $title }}</h1>
<p class="intro">{{ $name }} &nbsp; · &nbsp; 01-01-{{ $year }} t/m {{ $date($until) }} &nbsp; · &nbsp; {{ $parts->count() }} {{ $parts->count() === 1 ? 'leningdeel' : 'leningdelen' }}</p>
@if($parts->sum('pending'))
<p class="message warn"><strong>Voorlopig overzicht.</strong> Onbevestigde betalingen tot en met de peildatum ontbreken in de bedragen. Ook de beginstand kan hierdoor afwijken.</p>
@endif
<h2>{{ $borrower ? 'Totale hypotheekschuld' : 'Totaal uitgeleend' }}</h2>
<table>
<tr><td>Stand bij aanvang van {{ $year }}</td><td>{{ $euro($parts->sum('opening')) }}</td></tr>
<tr><td>Verstrekt in {{ $year }}</td><td>{{ $euro($parts->sum('draws')) }}</td></tr>
<tr><td>Aflossingen inclusief extra aflossingen</td><td>{{ $euro($parts->sum('repaid')) }}</td></tr>
<tr class="total"><td>Stand op {{ $date($until) }}</td><td>{{ $euro($parts->sum('closing')) }}</td></tr>
<tr><td>{{ $borrower ? 'Betaalde' : 'Ontvangen' }} rente in {{ $year }}</td><td>{{ $euro($parts->sum('paidInterest')) }}</td></tr>
@if($parts->contains('fullDebt', true))
<tr><td>Verrekende depotvergoeding</td><td>{{ $euro($parts->sum('depotCredit')) }}</td></tr>
<tr><td>Rente na depotvergoeding</td><td>{{ $euro($parts->sum('paidInterest') - $parts->sum('depotCredit')) }}</td></tr>
@endif
</table>
<h2>Per leningdeel</h2>
@foreach($parts as $part)
<div class="part">
<h3>{{ $part['name'] }} @if($part['reference']) · {{ $part['reference'] }} @endif</h3>
<p>{{ $part['kind'] === 'bank' ? 'Banklening' : 'Familielening' }} · Start {{ $date($part['start']) }}<br>
Leningnemers &nbsp; {{ $part['borrowers'] }} &nbsp; · &nbsp; Geldverstrekkers &nbsp; {{ $part['lenders'] }}</p>
<table class="compact">
<tr><th>Beginstand</th><th>Verstrekt</th><th>Afgelost</th><th>Eindstand</th><th>Rente</th></tr>
<tr>
@foreach(['opening', 'draws', 'repaid', 'closing', 'paidInterest'] as $field)
<td>{{ $euro($part[$field]) }}</td>
@endforeach
</tr>
</table>
@if($part['fullDebt'])
<p>Depotvergoeding {{ $euro($part['depotCredit']) }} &nbsp; · &nbsp; Rente na vergoeding {{ $euro($part['paidInterest'] - $part['depotCredit']) }}</p>
@endif
@if($part['pending'])
<p class="warn">Nog te controleren betalingen t/m {{ $date($until) }} &nbsp; {{ $part['pending'] }}</p>
@endif
</div>
@endforeach
<p class="message">De bedragen gelden voor de volledige leningdelen. Alleen bevestigde betalingen tellen mee, op de betaaldatum. Controleer de bedragen met je afschriften{{ $parts->contains('kind', 'bank') ? ' en de officiële jaaropgave van je bank' : '' }}.</p>
@endsection
