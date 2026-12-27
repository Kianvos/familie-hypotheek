<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Services\LoanLedger;
use App\Services\Timeline;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DocumentController extends Controller
{
    public function download(Request $request, int $loan, string $type, LoanLedger $ledger, Timeline $timeline): Response
    {
        $titles = ['jaar' => 'Jaaroverzicht', 'schema' => 'Aflossingsschema', 'lening' => 'Leningsovereenkomst',
            'schenking' => 'Schenkingsovereenkomst', 'rente' => 'Rentebrief', 'verdeling' => 'Draagplichtovereenkomst',
            'aangifte' => 'Checklist aangifte', 'betalingen' => 'Betalingsoverzicht',
            'schenkingen' => 'Schenkingsoverzicht', 'depot' => 'Bouwdepotoverzicht'];
        abort_unless(isset($titles[$type]), 404);
        $year = $request->integer('year', now()->year);
        abort_if($year < 1900 || $year > now()->year, 422);
        $loan = $ledger->withLoan($request->user(), $loan, fn (Loan $item) => $item);
        abort_if($type === 'depot' && ! $loan->depotTotal(), 404);
        $isGiftDocument = in_array($type, ['schenking', 'schenkingen']);
        abort_if($loan->kind === 'bank' && ($isGiftDocument || in_array($type, ['lening', 'rente'])), 404);
        abort_if($type === 'verdeling' && $loan->participants->where('role', 'borrower')->count() !== 2, 404);
        $annual = $isGiftDocument || in_array($type, ['jaar', 'betalingen', 'aangifte', 'depot']);
        $title = $titles[$type].($annual ? ' '.$year : '');
        $document = Pdf::loadView('document', [
            ...($isGiftDocument ? [
                'giftRows' => $loan->entries->where('kind', 'gift')->where('confirmed', true)
                    ->whereBetween('date', ["$year-01-01", "$year-12-31"])->sortBy('date'),
            ] : $ledger->report($loan, $year)),
            'isGiftDocument' => $isGiftDocument,
            'title' => $title, 'loan' => $loan, 'type' => $type, 'schedule' => $type === 'schema' ? $timeline->schedule($loan) : [],
            'euro' => fn (int $value) => '€ '.number_format($value / 100, 2, ',', '.'),
            'date' => fn (string $iso) => date('d-m-Y', strtotime($iso)),
            'pct' => fn (int $bp) => number_format($bp / 100, 2, ',', '.').'%',
            'method' => ['linear' => 'Lineair', 'annuity' => 'Annuïtair', 'interest' => 'Aflossingsvrij'][$loan->method],
        ])->setPaper('a4');
        $document->render();
        $canvas = $document->getDomPDF()->getCanvas();
        $canvas->page_text(505, 798, '{PAGE_NUM} / {PAGE_COUNT}', null, 9, [0.25, 0.35, 0.32]);

        return $document->download(Str::slug($isGiftDocument ? $title : $loan->name.' '.$title).'.pdf')->header('Cache-Control', 'private, no-store');
    }
}
