<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
@page { margin: 44pt 46pt 65pt; }
body{font-family:"DejaVu Sans",sans-serif;font-size:9pt;line-height:1.55;color:#223a37;margin:0}
header{border-bottom:1pt solid #d5e0dc;padding-bottom:10pt;font-size:15pt;font-weight:bold;color:#17594c}
header span{float:right;font-size:9pt;color:#49665e;font-weight:normal;margin-top:6pt}
footer{position:fixed;left:0;right:0;bottom:-37pt;border-top:1pt solid #d5e0dc;color:#49665e;font-size:8pt;padding-top:8pt}
h1{font-size:21pt;margin:13pt 0 2pt;line-height:1.3}
h2{font-size:12pt;color:#17594c;margin:15pt 0 5pt;page-break-after:avoid}
p{margin:5pt 0} .intro{color:#547069;margin-bottom:12pt}
table{width:100%;border-collapse:collapse;font-size:9pt}
th,td{text-align:right;padding:5pt 5pt;border-bottom:1pt solid #e6ece9}
th{background:#e8f4ec;font-size:8pt;color:#295348}
td:first-child, th:first-child{text-align:left}
td:first-child{color:#435c56}
.info td{text-align:left;vertical-align:top;padding:4pt 5pt}
.info td:first-child{width:30%}
.message{background:#eff6f0;padding:9pt 11pt;margin-top:12pt;page-break-inside:avoid}
.warn{background:#fff1df}
.compact{font-size:8pt}
.compact td,.compact th {padding:4pt}
.sign{page-break-inside:avoid}
.sign td{width:50%;padding:28pt 0 6pt;text-align:left;}
</style>
</head>
<body>
<footer>Huisboek &nbsp; / &nbsp; {{ $isGiftDocument ? $title : \Illuminate\Support\Str::limit($loan->name,46) }} &nbsp; / &nbsp; {{ now()->format('d-m-Y') }}</footer>
@if($isGiftDocument)
<header>Huisboek</header>
<h1>{{ $title }}</h1>
<table class="info">
<tr><td>Schenker(s)</td><td>{{ $loan->names('lender') }}</td></tr>
<tr><td>Ontvanger(s)</td><td>{{ $loan->names('borrower') }}</td></tr>
</table>
@else
<header><span>{{ $loan->kind==='family'?'Familielening':'Banklening' }} &nbsp; {{ $loan->reference }}</span>Huisboek</header>
<h1>{{ $title }}</h1>
<p class="intro">{{ $loan->name }} @if($loan->address) · {{ $loan->address }} @endif</p>
<table class="info">
<tr><td>Leningnemers</td><td>{{ $loan->names('borrower') }}</td></tr>
<tr><td>Geldverstrekker(s)</td><td>{{ $loan->names('lender') }}</td></tr>
<tr><td>Doel</td><td>{{ $loan->purpose }}</td></tr>
<tr><td>Hoofdsom / start</td><td>{{ $euro($loan->principal) }} &nbsp; / &nbsp; {{ $date($loan->start) }}</td></tr>
<tr><td>Oorspronkelijk</td><td>{{ $method }} · {{ $loan->months }} maanden · {{ $pct($loan->rate) }} per jaar</td></tr>
</table>
@endif
@if($type==='schenkingen')
<h2>Schenkingen per datum</h2>
<table><thead><tr><th>Datum</th><th>Notitie</th><th>Bedrag</th></tr></thead>
@forelse($giftRows as $gift)
<tr><td>{{ $date($gift->date) }}</td><td>{{ $gift->note }}</td><td>{{ $euro($gift->amount) }}</td></tr>
@empty
<tr><td colspan="3">Geen schenkingen geregistreerd in dit jaar.</td></tr>
@endforelse
<tr><td colspan="2"><strong>Totaal geschonken</strong></td><td><strong>{{ $euro($giftRows->sum('amount')) }}</strong></td></tr>
</table>
@elseif($type==='depot')
@php($withdrawals = $rows->where('kind','draw'))
@php($available = $depotOpening)
<h2>Bouwdepot tot en met {{ $date($until) }}</h2>
<p>{{ $loan->fullDebt() ? 'Rente over de hele lening. De afgesproken vergoeding over het ongebruikte depot bedraagt '.$pct($loan->depot_rate).' per jaar.' : 'Rente over het opgenomen bedrag vanaf de opnamedatum.' }}</p>
<table class="compact"><thead><tr><th>Datum</th><th style="text-align:left;width:43%">Omschrijving</th><th>Opname</th><th>Resteert</th></tr></thead>
<tr><td>{{ $date(max($loan->start,$year.'-01-01')) }}</td><td style="text-align:left">Beginsaldo</td><td></td><td>{{ $euro($available) }}</td></tr>
@foreach($withdrawals as $draw)
@php($available -= $draw->amount)
<tr><td>{{ $date($draw->date) }}</td><td style="text-align:left;overflow-wrap:break-word">{{ $draw->note ?: 'Opname' }}</td><td>{{ $euro($draw->amount) }}</td><td>{{ $euro($available) }}</td></tr>
@endforeach
<tr><td colspan="2"><strong>Opgenomen in {{ $year }}</strong></td><td><strong>{{ $euro($withdrawals->sum('amount')) }}</strong></td><td><strong>{{ $euro($available) }}</strong></td></tr>
</table>
@if($loan->deferredCredit())
<p class="message">Depotsaldo op {{ $date($until) }} &nbsp; <strong>{{ $euro($available + $heldCredit) }}</strong>. Daarvan is {{ $euro($available) }} beschikbaar voor opnames en {{ $euro($heldCredit) }} bijgeschreven rente die nog wordt verrekend. Controleer het berekende saldo met de bank.</p>
@endif
<h2>Bevestigde rente per betaaldatum</h2>
@if($pending)<p class="message warn">Er zijn nog {{ $pending }} ongecontroleerde betalingen tot de peildatum. Deze zijn buiten de bedragen gehouden.</p>@endif
<table class="compact"><thead><tr><th>Betaald op</th><th>Termijn</th><th>Betaalde rente</th>@if($loan->fullDebt())<th>Verrekend</th><th>Rente na vergoeding</th><th>Maandbedrag</th>@endif</tr></thead>
@foreach($rows->where('kind','payment') as $payment)
<tr><td>{{ $date($payment->date) }}</td><td>{{ $payment->period }}</td><td>{{ $euro($payment->interest) }}</td>@if($loan->fullDebt())<td>{{ $euro($payment->depot_credit) }}</td><td>{{ $euro($payment->interest-$payment->depot_credit) }}</td><td>{{ $euro($payment->netAmount()) }}</td>@endif</tr>
@endforeach
<tr><td colspan="2"><strong>Totaal in {{ $year }}</strong></td><td><strong>{{ $euro($paidInterest) }}</strong></td>@if($loan->fullDebt())<td>{{ $euro($depotCredit) }}</td><td>{{ $euro($paidInterest - $depotCredit) }}</td><td><strong>{{ $euro($netInstalments) }}</strong></td>@endif</tr>
</table>
<p class="message">Controleer de betalingen met je afschriften. Bewaar ook facturen en betaalbewijzen. De fiscaal aftrekbare rente kan afwijken.</p>
@elseif(in_array($type,['jaar','betalingen']))
@if($pending)<p class="message warn">Voorlopig overzicht. Er zijn {{ $pending }} automatische termijnen tot en met de peildatum die nog niet zijn gecontroleerd. Deze ontbreken in de bedragen, mogelijk ook in het beginsaldo.</p>@endif
<h2>Geregistreerde betalingen t/m {{ $date($until) }}</h2>
<table>
<tr><td>Schuld bij aanvang van het jaar</td><td>{{ $euro($opening) }}</td></tr>
<tr><td>Verstrekt in {{ $year }} @unless($loan->fullDebt())(inclusief opnames)@endunless</td><td>{{ $euro($draws) }}</td></tr>
<tr><td>Aflossingen inclusief extra aflossingen</td><td>{{ $euro($repaid) }}</td></tr>
<tr><td><strong>Schuld op {{ $date($until) }}</strong></td><td><strong>{{ $euro($closing) }}</strong></td></tr>
<tr><td><strong>Betaalde rente in {{ $year }}</strong></td><td><strong>{{ $euro($paidInterest) }}</strong></td></tr>
@if($loan->fullDebt())
<tr><td>Verrekende depotvergoeding in {{ $year }}</td><td>{{ $euro($depotCredit) }}</td></tr>
<tr><td>Rente na depotvergoeding</td><td>{{ $euro($paidInterest - $depotCredit) }}</td></tr>
<tr><td><strong>Maandtermijnen na depotvergoeding</strong> (excl. extra aflossingen)</td><td><strong>{{ $euro($netInstalments) }}</strong></td></tr>
@endif
</table>
@if($type==='jaar')
<p class="message">Deze administratie telt bevestigde betalingen op de betaaldatum. Controleer de bedragen met bankafschriften en de afspraken met de geldverstrekker. De fiscaal aftrekbare rente kan afwijken. @if($loan->kind==='bank')Gebruik ook de officiële jaaropgave van je bank.@endif</p>
<h2>Bij de aangifte</h2>
<p>Bewaar de ondertekende overeenkomst, het aflossingsschema, betaalbewijzen en de onderbouwing van de rente. Houd de gegevens van de geldverstrekker bij de hand. Vul gevraagde identificatienummers rechtstreeks in bij de Belastingdienst.</p>
@else
<h2>Transacties per betaaldatum</h2>
@if($loan->fullDebt())<p>Het bedrag per termijn is de rente plus de aflossing, verminderd met de depotvergoeding.</p>@endif
<table class="compact"><thead><tr><th>Datum</th><th>Soort</th><th>Termijn</th><th>Rente</th>@if($loan->fullDebt())<th>Verrekend</th>@endif<th>Bedrag</th></tr></thead>
@foreach($rows as $item)
<tr><td>{{ $date($item->date) }}</td><td>{{ ['extra'=>'Extra aflossing','draw'=>'Opname','payment'=>'Termijn'][$item->kind] }}</td><td>{{ $item->period }}</td><td>{{ $euro($item->interest) }}</td>@if($loan->fullDebt())<td>{{ $euro($item->depot_credit) }}</td>@endif<td>{{ $euro($item->netAmount()) }}</td></tr>
@endforeach</table>
@endif
@elseif($type==='schema')
<h2>Maandtermijnen en verwachte restschuld</h2>
<p>De prognose gebruikt het jaarpercentage gedeeld door twaalf. De laatste termijn corrigeert afronding. Geregistreerde termijnen volgen de administratie.
@if($loan->depotTotal())De berekening weegt het saldo per kalenderdag. Opnames en extra aflossingen tellen mee vanaf de boekingsdatum. @if($loan->fullDebt())De depotvergoeding is al van het maandbedrag afgetrokken.@endif
@else Extra aflossingen werken door vanaf de eerstvolgende volledige rentemaand. @endif</p>
<table class="compact">
<thead><tr><th>Termijn</th><th>Vervaldag</th><th>Rente</th><th>Aflossing</th>@if($loan->fullDebt())<th>Verrekend</th>@endif<th>Bedrag</th><th>Restschuld</th></tr></thead>
@foreach($schedule as $row)
<tr><td>{{ $row['period'] }}</td><td>{{ $date($row['date']) }}</td><td>{{ $euro($row['interest']) }}</td><td>{{ $euro($row['amount']-$row['interest']) }}</td>@if($loan->fullDebt())<td>{{ $euro($row['depot_credit']) }}</td>@endif<td>{{ $euro($row['net_amount']) }}</td><td>{{ $euro($row['balance']) }}</td></tr>
@endforeach</table>
@elseif($type==='aangifte')
<h2>Gegevens voor je aangifte inkomstenbelasting</h2>
<p>Geef de gegevens van een familielening vanaf 2013 zelf door in je aangifte onder hypotheken en andere schulden. Bewaar bewijsstukken voor eventuele vragen.</p>
@foreach(['De ondertekende overeenkomst met het doel, de hoofdsom, de ingangsdatum, de looptijd, het rentepercentage en de aflosverplichting.', 'De naam, het adres en indien gevraagd het BSN of RSIN van de geldverstrekker. Vul identificatienummers alleen in bij de Belastingdienst.', 'Jaaroverzichten, het aflossingsschema en bankafschriften van daadwerkelijk betaalde rente en aflossingen. Controleer ook de officiële bankopgave.', 'Bewijs van besteding aan de eigen woning, zoals de nota van afrekening of verbouwingsfacturen. Bewaar vergelijkbare renteaanbiedingen.', 'Bewijzen van afzonderlijke schenkingen en een eventuele aangifte schenkbelasting. Controleer de vrijstelling voor jouw situatie.'] as $line)
<p style="margin-top:11pt">□ &nbsp; {{ $line }}</p>
@endforeach
<p class="message">Controleer de voorwaarden voor renteaftrek, waaronder het gebruik voor de eigen woning, een marktconforme rente, daadwerkelijke betaling en de regels voor fiscale partners. Voor nieuwe leningen vanaf 2013 geldt doorgaans ten minste annuïtair of lineair aflossen binnen 30 jaar. Vraag bij twijfel fiscaal advies.</p>
@else
<p class="message warn">Concept om samen aan te vullen en te laten controleren. @unless($isGiftDocument)Dit document vestigt geen hypotheekrecht. @endunless Bespreek de juridische en fiscale gevolgen met een deskundige.</p>
@if($type==='lening')
<h2>Hoofdsom en betaling</h2>
<p>De hierboven genoemde geldverstrekker(s) verstrekken aan de leningnemer(s) een lening met een hoofdsom van {{ $euro($loan->principal) }} voor {{ $loan->purpose }}. Bij aanvang wordt {{ $euro($loan->initial_draw) }} direct uitbetaald. @if($loan->depotTotal())Het bouwdepot bedraagt bij aanvang {{ $euro($loan->depotTotal()) }}. @endif
@if($loan->fullDebt())De rente wordt berekend over de hele openstaande lening. De vergoeding over het ongebruikte bouwdepot bedraagt {{ $pct($loan->depot_rate) }} per jaar.
@else De leningnemer(s) betalen rente over het opgenomen, nog uitstaande bedrag. @endif</p>
<p>Betaling vindt elke maand plaats op dag {{ $loan->day }} van {{ $loan->arrears?'de volgende maand':'dezelfde maand' }}, uiterlijk de laatste dag van die maand. Het bijgevoegde aflossingsschema geeft de maandbedragen en resterende schuld weer. Een eventueel restant is bij het einde van de looptijd verschuldigd.</p>
<h2>Aanvullende afspraken</h2>
<p style="white-space:pre-line">{{ $loan->terms ?: 'Vul de afspraken over de rentevaste periode, vervroegd aflossen, zekerheden, betalingsachterstand en opeisbaarheid aan.' }}</p>
@elseif($type==='rente')
<h2>Bevestiging van de renteafspraak</h2>
<p>De aanvangsrente per {{ $date($loan->start) }} bedraagt {{ $pct($loan->rate) }} op jaarbasis. De maandrente wordt berekend over de openstaande hoofdsom volgens het aflossingsschema.</p>
<p>Rentevast tot ...................................... &nbsp; Volgende herziening ......................................</p>
<p>Voeg de vergelijkbare renteaanbiedingen en onderbouwing van de rente toe.</p>
@elseif($type==='schenking')
<h2>Afzonderlijke schenkingen</h2>
<p>De hierboven genoemde schenker(s) verklaren de volgende bedragen te hebben geschonken aan de ontvanger(s). De ontvanger(s) aanvaarden deze schenkingen.</p>
<table><tr><th>Datum</th><th>Toelichting</th><th>Bedrag</th></tr>
@forelse($giftRows as $gift)
<tr><td>{{ $date($gift->date) }}</td><td>{{ $gift->note }}</td><td>{{ $euro($gift->amount) }}</td></tr>
@empty
<tr><td>.....................................</td><td>.....................................</td><td>€ ........................</td></tr>
@endforelse</table>
<p>Vul per schenking de precieze schenkers, ontvangers, verdeling en eventuele voorwaarden aan. Controleer afzonderlijk of aangifte schenkbelasting nodig is.</p>
@else
<h2>Onderlinge draagplicht</h2>
<p>De leningnemers spreken af dat zij de schuld, aflossingen en rente onderling in de volgende verhouding dragen. Deze verdeling betreft hun onderlinge verhouding.</p>
@foreach($loan->participants->where('role','borrower')->values() as $index=>$person)
<p>{{ $person->name }} &nbsp; · &nbsp; {{ $index ? 100-$loan->share : $loan->share }}%</p>
@endforeach
<p>Vul de afspraken over verrekening bij verkoop, uit elkaar gaan en afwijkende eigen inbreng aan.</p>
@endif
@if(in_array($type,['lening','rente']))
@foreach($loan->changes ?? [] as $period=>$change)
<p>Vanaf {{ $period }} · {{ $pct($change['rate']) }} · {{ $change['months'] }} maanden resterend · {{ $change['pause'] }} maanden aflossingspauze</p>
@endforeach
@endif
<div class="sign"><h2>Plaats, datum en ondertekening</h2>
<table><tr><td>{{ $isGiftDocument ? 'Ontvanger(s)' : 'Leningnemer(s)' }}</td>@if($type!=='verdeling')<td>{{ $isGiftDocument ? 'Schenker(s)' : 'Geldverstrekker(s)' }}</td>@else<td>Tweede leningnemer</td>@endif</tr></table></div>
@endif
</body></html>
