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
@yield('styles')
</style>
</head>
<body>
<footer>Familiehypotheek &nbsp; / &nbsp; {{ $footer }} &nbsp; / &nbsp; {{ now()->format('d-m-Y') }}</footer>
@yield('content')
</body>
</html>
