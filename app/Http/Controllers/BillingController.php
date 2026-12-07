<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Customer;
use App\Models\Entity;
use App\Support\BillingPosting;
use App\Support\FinancialYears;
use Session;

/** Sales invoices (kind = sales) and purchase bills (kind = purchase): the same screens, mirrored. */
class BillingController extends Controller
{
    private function kind(Request $r)
    {
        if (in_array($r->input('kind'), ['credit', 'debit'], true)) { return $r->input('kind'); }
        return in_array($r->segment(2), ['bills','manage-bill']) || $r->input('kind') === 'purchase' ? 'purchase' : 'sales';
    }

    /** The invoice or bill a note is raised against: same company, posted, not void. */
    private function original($id, $noteKind)
    {
        return DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('id', $id)
            ->where('kind', $noteKind === 'credit' ? 'sales' : 'purchase')->whereIn('status', ['open', 'part'])->first();
    }

    private function base($kind) { return 'merchant/' . (in_array($kind, ['sales', 'credit']) ? 'invoices' : 'bills'); }

    /** Opens the normal invoice or bill form, filled from the original, to raise a credit or debit note. */
    public function raiseNote(Request $request, $id)
    {
        $o = DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('id', $id)->first();
        abort_unless($o && in_array($o->kind, ['sales', 'purchase']), 404);
        $noteKind = $o->kind === 'sales' ? 'credit' : 'debit';
        if (!$this->original($id, $noteKind)) { return redirect($this->base($o->kind) . '/' . $id)->with('error_msg', 'A note can be raised only against a posted ' . ($o->kind === 'sales' ? 'invoice' : 'bill') . ' that is not void.'); }
        $request->merge(['kind' => $noteKind]);
        return $this->create($request, $o);
    }

    private function merchant() { return Session::get('merchant_id'); }

    public function index(Request $request)
    {
        $kind = $this->kind($request);
        $kinds = $kind === 'sales' ? ['sales', 'credit'] : ['purchase', 'debit'];   // notes are listed with the invoices or bills
        $filter = $request->input('show', 'all');
        $q = DB::table('billing_docs')->where('merchant_id', $this->merchant())->whereIn('kind', $kinds);
        $years = DB::table('billing_docs')->where('merchant_id', $this->merchant())->whereIn('kind', $kinds)->whereNotNull('fyear')->distinct()->pluck('fyear')->all();
        $year = $request->input('year', FinancialYears::current());
        $yearOptions = FinancialYears::options($years, $year, (bool) $request->input('closed'));
        if ($year !== 'all') { $q->where(function ($w) use ($year) { $w->where('fyear', $year)->orWhereNull('fyear'); }); }
        $today = date('Y-m-d');
        if ($filter === 'draft') { $q->where('status', 'draft'); }
        elseif ($filter === 'unpaid') { $q->whereIn('status', ['open', 'part']); }
        elseif ($filter === 'overdue') { $q->whereIn('status', ['open', 'part'])->where('due_date', '<', $today); }
        elseif ($filter === 'paid') { $q->where('status', 'paid'); }
        $docs = $q->orderByDesc('doc_date')->orderByDesc('id')->get();
        $all = DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('kind', $kind)->whereIn('status', ['open', 'part'])->whereNotNull('due_date')->where('due_date', '<', $today)->get();
        return view('billing.index', [
            'kind' => $kind, 'docs' => $docs, 'filter' => $filter, 'year' => $year, 'year_options' => $yearOptions,
            'overdue_count' => $all->count(), 'overdue_total' => $all->sum(fn($d) => $d->total - $d->settled),
        ]);
    }

    public function create(Request $request, $against = null)
    {
        $kind = $this->kind($request);
        $parties = Customer::where('merchant', $this->merchant())->where('status', 1)
            ->where('type', in_array($kind, ['sales', 'credit']) ? 1 : 4)->orderBy('first_name')->get();
        $heads = DB::table('head')->where('status', 1)->orderBy('name')->get(['id', 'name']);
        $departments = DB::table('departments')->where('merchant_id', $this->merchant())->where('active', 1)->orderBy('name')->get(['id', 'name']);
        $products = DB::table('products')->where('merchant_id', $this->merchant())->where('status', 1)->orderBy('name')->get();
        $entity = FinancialYears::entity();
        $issues = []; foreach ($parties as $pp) { $issues[$pp->id] = \App\Support\PartyChecks::issues($pp, $kind); }
        $aLines = $against ? DB::table('billing_doc_lines')->where('doc_id', $against->id)->get() : collect();
        return view('billing.form', ['against' => $against, 'aLines' => $aLines, 'departments' => $departments, 'issues' => $issues, 'kind' => $kind, 'parties' => $parties, 'heads' => $heads, 'products' => $products, 'entity' => $entity]);
    }

    public function store(Request $request)
    {
        $kind = $this->kind($request);
        $request->validate([
            'doc_date' => 'required|date', 'party_id' => 'required|integer',
            'description' => 'required|array|min:1',
        ]);
        $orig = null;
        if (in_array($kind, ['credit', 'debit'])) {
            $orig = $this->original((int) $request->input('against_id'), $kind);
            if (!$orig) { return redirect('merchant/' . ($kind === 'credit' ? 'manage-invoice' : 'manage-bill'))->with('error_msg', 'The original document was not found, or is not posted.'); }
            $request->merge(['party_id' => $orig->party_id]);
        }
        $party = Customer::where('merchant', $this->merchant())->find($request->input('party_id'));
        if (!$party) { return back()->withInput()->withErrors(['party_id' => 'Choose a party from the list.']); }
        $entity = FinancialYears::entity();
        $supply = $orig ? $orig->supply : BillingPosting::supplyType($entity ? $entity->state : '', $party->billing_state);
        $lines = [];
        foreach ($request->input('description') as $i => $desc) {
            $qty = (float) ($request->input('qty')[$i] ?? 0); $rate = (float) ($request->input('rate')[$i] ?? 0);
            if (trim((string) $desc) === '' && $qty * $rate == 0) { continue; }
            $lines[] = [
                'description' => $desc, 'qty' => $qty, 'rate' => $rate, 'tax_rate' => (float) ($request->input('tax_rate')[$i] ?? 0),
                'head_id' => $request->input('head_id')[$i] ?? null, 'hsn' => $request->input('hsn')[$i] ?? null,
                'product_id' => $request->input('product_id')[$i] ?? null, 'department_id' => $request->input('department_id')[$i] ?? null,
            ];
        }
        if (!$lines) { return back()->withInput()->withErrors(['description' => 'Add at least one line with an amount.']); }
        if (in_array($kind, ['purchase', 'debit'])) {
            foreach ($lines as $l) { if (empty($l['head_id'])) { return back()->withInput()->withErrors(['description' => 'Choose an expense account for every bill line.']); } }
        }
        $t = BillingPosting::totals($lines, $supply);
        if ($orig) {
            $left = round($orig->total - $orig->settled, 2);
            if ($t['total'] > $left + 0.004) { return back()->withInput()->withErrors(['description' => 'The note total ' . number_format($t['total'], 2) . ' is more than the ' . number_format($left, 2) . ' still owed on ' . $orig->number . '.']); }
        }
        $name = $party->display_name ?: trim($party->first_name . ' ' . $party->last_name);
        $id = DB::transaction(function () use ($request, $kind, $party, $name, $supply, $t, $lines, $orig) {
            $id = DB::table('billing_docs')->insertGetId([
                'merchant_id' => $this->merchant(), 'kind' => $kind, 'doc_date' => $request->input('doc_date'),
                'due_date' => $request->input('due_date') ?: $request->input('doc_date'),
                'party_id' => $party->id, 'party_name' => $name, 'supply' => $supply, 'status' => 'draft',
                'reference' => $request->input('reference'), 'notes' => $request->input('notes'),
                'created_by' => Session::get('id'), 'created_at' => now(), 'updated_at' => now(),
                'against_id' => $orig ? $orig->id : null,
            ] + $t);
            foreach ($lines as $l) {
                DB::table('billing_doc_lines')->insert([
                    'doc_id' => $id, 'product_id' => $l['product_id'] ?: null, 'head_id' => $l['head_id'] ?: null,
                    'description' => $l['description'], 'hsn' => $l['hsn'], 'qty' => $l['qty'], 'rate' => $l['rate'],
                    'tax_rate' => $l['tax_rate'], 'department_id' => $l['department_id'] ?: null, 'amount' => round($l['qty'] * $l['rate'], 2), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return $id;
        });
        $warn = collect(\App\Support\PartyChecks::issues($party, $kind))->where('level', 'warn')->pluck('text')->implode(' ');
        if ($warn) { session()->flash('warn_msg', $party->display_name . ': ' . $warn); }
        if ($request->input('action') === 'post') {
            try {
                $no = BillingPosting::post($id);
                return redirect($this->base($kind) . '/' . $id)->with('success_msg', 'Posted as ' . $no . '.');
            } catch (\Throwable $e) {
                return redirect($this->base($kind) . '/' . $id)->with('error_msg', 'Saved as a draft. Not posted: ' . $e->getMessage());
            }
        }
        return redirect($this->base($kind) . '/' . $id)->with('success_msg', 'Saved as a draft.');
    }

    public function show(Request $request, $id)
    {
        $doc = DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('id', $id)->first();
        abort_unless($doc, 404);
        $lines = DB::table('billing_doc_lines')->where('doc_id', $id)->get();
        $settlements = DB::table('billing_settlements as s')->join('statement as st', 'st.id', '=', 's.statement_id')
            ->where('s.doc_id', $id)->get(['s.*', 'st.st_date', 'st.remark', 'st.voucher_no']);
        $heads = DB::table('head')->pluck('name', 'id');
        $notes = DB::table('payment_notes')->where('doc_id', $id)->whereIn('mode', ['Cheque', 'Cash'])->orderBy('id')->get();
        $lineSettlements = DB::table('billing_settlements as s')->join('statement as st', 'st.id', '=', 's.statement_id')->where('s.doc_id', $id)
            ->where('st.voucher_no', 'not like', 'PYV-%')->where('st.voucher_no', 'not like', 'RCV-%')->get(['s.*', 'st.st_date', 'st.remark', 'st.voucher_no']);
        $banks = DB::table('head')->where('account_type_id', 3)->where('status', 1)->orderBy('name')->get(['id', 'name']);
        $party = DB::table('customer')->where('id', $doc->party_id)->first();
        $tdsSuggest = \App\Support\TdsChecks::suggest($doc, $party);
        $partyIssues = \App\Support\PartyChecks::issues($party, $doc->kind);
        $headsAll = DB::table('head')->where('status', 1)->orderBy('name')->get(['id', 'name']);
        $origDoc = $doc->against_id ? DB::table('billing_docs')->where('id', $doc->against_id)->first() : null;
        $noteDocs = in_array($doc->kind, ['sales', 'purchase']) ? DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('against_id', $id)->orderBy('id')->get() : collect();
        $askTds = $doc->kind === 'purchase' && in_array($doc->status, ['open', 'part']) && $party && !(int) ($party->tds_asked ?? 0);
        return view('billing.show', ['askTds' => $askTds, 'party' => $party, 'origDoc' => $origDoc, 'noteDocs' => $noteDocs, 'headsAll' => $headsAll, 'partyIssues' => $partyIssues, 'tdsSuggest' => $tdsSuggest, 'notes' => $notes, 'lineSettlements' => $lineSettlements, 'me' => Session::get('id'), 'banks' => $banks, 'doc' => $doc, 'lines' => $lines, 'settlements' => $settlements, 'heads' => $heads]);
    }

    /** Sets the expense account on each line of a draft purchase bill (for example one created from GSTR-2B). */
    public function accounts(Request $request, $id)
    {
        $doc = DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('id', $id)->where('status', 'draft')->first();
        abort_unless($doc, 404);
        foreach ((array) $request->input('head_id') as $lineId => $headId) {
            if ($headId && DB::table('head')->where('id', $headId)->where('status', 1)->exists()) {
                DB::table('billing_doc_lines')->where('id', $lineId)->where('doc_id', $id)->update(['head_id' => $headId, 'updated_at' => now()]);
            }
        }
        return back()->with('success_msg', 'Accounts saved.');
    }

    public function post(Request $request, $id)
    {
        $doc = DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('id', $id)->first();
        abort_unless($doc, 404);
        $base = $this->base($doc->kind) . '/' . $id;
        try {
            $no = BillingPosting::post($id);
            return redirect($base)->with('success_msg', 'Posted as ' . $no . '.');
        } catch (\Throwable $e) {
            return redirect($base)->with('error_msg', 'Not posted: ' . $e->getMessage());
        }
    }

    /** The PDF of a posted invoice or note: the copy kept at posting, or made now (always made now when void, so it shows VOID). */
    public function pdf($id)
    {
        $doc = DB::table('billing_docs')->where('merchant_id', $this->merchant())->where('id', $id)->first();
        abort_unless($doc && $doc->number && in_array($doc->kind, ['sales', 'credit', 'debit']), 404);
        $path = \App\Support\InvoicePdf::path($doc);
        if ($doc->status === 'void' || !is_file($path)) {
            $bytes = \App\Support\InvoicePdf::render($id);
            if ($doc->status !== 'void') { @file_put_contents($path, $bytes); }
            return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $doc->number . '.pdf"']);
        }
        return response()->file($path, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $doc->number . '.pdf"']);
    }
}
