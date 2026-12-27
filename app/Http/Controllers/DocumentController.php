<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Services\LoanLedger;
use App\Services\Timeline;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DocumentController extends Controller
{
    public function combined(Request $request, LoanLedger $ledger): Response
    {
        $data = $request->validate([
            'year' => 'required|integer|between:1900,'.now()->year,
            'role' => 'required|string|in:borrower,lender',
        ]);
        $year = (int) $data['year'];
        $user = $request->user()->fresh();
        $parts = Loan::visibleTo($user, $data['role'])
            ->where('start', '<=', min("$year-12-31", today()->toDateString()))
            ->orderBy('kind')->orderBy('id')->pluck('id')
            ->map(fn (int $id): array => $ledger->withLoan($user, $id, function (Loan $loan) use ($ledger, $year): array {
                return [
                    ...Arr::only($ledger->report($loan, $year), [
                        'until', 'opening', 'draws', 'repaid', 'closing', 'paidInterest', 'depotCredit', 'pending',
                    ]),
                    ...$loan->only(['name', 'reference', 'kind', 'start']),
                    'borrowers' => $loan->names('borrower'), 'lenders' => $loan->names('lender'),
                    'fullDebt' => $loan->fullDebt(),
                ];
            }));
        abort_if($parts->isEmpty(), 404);
        $borrower = $data['role'] === 'borrower';
        $title = 'Gecombineerd jaaroverzicht '.$year;

        return $this->pdf('combined-statement', [
            'title' => $title, 'footer' => $title, 'parts' => $parts, 'borrower' => $borrower,
            'year' => $year, 'until' => $parts->first()['until'], 'name' => $user->name,
        ], $title.' '.($borrower ? 'leningnemer' : 'geldgever'));
    }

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

        return $this->pdf('document', [
            ...($isGiftDocument ? [
                'giftRows' => $loan->entries->where('kind', 'gift')->where('confirmed', true)
                    ->whereBetween('date', ["$year-01-01", "$year-12-31"])->sortBy('date'),
            ] : $ledger->report($loan, $year)),
            'isGiftDocument' => $isGiftDocument,
            'footer' => $isGiftDocument ? $title : Str::limit($loan->name, 46),
            'title' => $title, 'loan' => $loan, 'type' => $type, 'schedule' => $type === 'schema' ? $timeline->schedule($loan) : [],
            'pct' => fn (int $bp): string => number_format($bp / 100, 2, ',', '.').'%',
            'method' => ['linear' => 'Lineair', 'annuity' => 'Annuïtair', 'interest' => 'Aflossingsvrij'][$loan->method],
        ], $isGiftDocument ? $title : $loan->name.' '.$title);
    }

    private function pdf(string $view, array $data, string $filename): Response
    {
        $document = Pdf::loadView($view, [
            ...$data,
            'euro' => fn (int $value): string => '€ '.number_format($value / 100, 2, ',', '.'),
            'date' => fn (string $iso): string => date('d-m-Y', strtotime($iso)),
        ])->setPaper('a4');
        $document->render();
        $canvas = $document->getDomPDF()->getCanvas();
        $canvas->page_text(505, 798, '{PAGE_NUM} / {PAGE_COUNT}', null, 9, [0.25, 0.35, 0.32]);

        return $document->download(Str::slug($filename).'.pdf')->header('Cache-Control', 'private, no-store');
    }
}
