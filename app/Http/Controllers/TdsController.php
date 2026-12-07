<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\TdsReturn;
use App\Support\TdsDue;
use Session;

/** TDS deposits with their challan details, and the quarterly return working papers. */
class TdsController extends Controller
{
    private function quarter(Request $r)
    {
        $qs = TdsReturn::quarters();
        $key = (string) $r->input('q');
        foreach ($qs as $x) { if ($x['key'] === $key) { return [$x, $qs]; } }
        return [$qs[0] ?? null, $qs];
    }

    public function index(Request $request)
    {
        $tab = in_array($request->input('tab'), ['return', 'checks'], true) ? $request->input('tab') : 'deposits';
        [$cur, $qs] = $this->quarter($request);
        $data = ['tab' => $tab, 'quarters' => $qs, 'cur' => $cur, 'months' => TdsDue::months()];
        if ($tab === 'checks') {
            $fy = (int) $request->input('fy', $cur ? $cur['fy'] : \App\Support\TdsReturn::quarterOf(date('Y-m-d'))[0]);
            [$from, $to] = \App\Support\TdsChecks::fyRange($fy);
            $data += ['fy' => $fy, 'annual' => \App\Support\TdsChecks::annual($fy), 'nopan' => \App\Support\TdsChecks::noPan($from, $to), 'limits' => \App\Support\TdsChecks::LIMITS,
                'recon' => session('tds_recon'), 'partyRows' => $cur ? \App\Support\TdsChecks::byPan(...\App\Support\TdsReturn::quarterRange($cur['fy'], $cur['q'])) : []];
        } elseif ($tab === 'deposits') {
            $data['deposits'] = TdsReturn::deposits();
        } elseif ($cur) {
            [$from, $to] = TdsReturn::quarterRange($cur['fy'], $cur['q']);
            $ded = TdsReturn::deductions($from, $to);
            $data += ['ded' => $ded, 'monthly' => TdsReturn::monthly($cur['fy'], $cur['q'], $ded), 'challans' => $this->challans($cur), 'due' => TdsReturn::filingDue($cur['fy'], $cur['q']), 'form' => TdsReturn::formName($cur['fy'])];
            if ($cur['fy'] >= 2026) { $data['file'] = \App\Support\TdsFile::build($cur['fy'], $cur['q']); $data['rd'] = \App\Support\TdsFile::details(); }
        }
        return view('tds.index', $data);
    }

    private function challans($cur)
    {
        [$from] = TdsReturn::quarterRange($cur['fy'], $cur['q']);
        $months = [date('Y-m', strtotime($from)), date('Y-m', strtotime($from . ' +1 month')), date('Y-m', strtotime($from . ' +2 months'))];
        return DB::table('tds_challans as c')->join('statement as s', 's.id', '=', 'c.statement_id')->where('c.merchant_id', Session::get('merchant_id'))->whereIn('c.for_month', $months)
            ->orderBy('c.for_month')->orderBy('s.st_date')->get(['c.*', 's.st_date', 's.debit']);
    }

    public function returnDetails(Request $request)
    {
        $v = $request->validate(['resp_name' => 'required|max:75', 'resp_designation' => 'required|max:20', 'resp_pan' => ['required', 'regex:/^[A-Za-z]{5}[0-9]{4}[A-Za-z]$/'], 'resp_address' => 'required|max:120',
            'resp_state' => 'required|max:40', 'resp_pin' => ['required', 'regex:/^\d{6}$/'], 'resp_email' => 'required|email|max:75', 'resp_phone' => ['required', 'regex:/^\d{10}$/'],
            'deductor_type' => 'required|in:K,A,C,D,E,G,H,I,J,L,M,N,P,Q,S,T,U', 'filed_earlier' => 'required|in:Y,N', 'prev_token' => 'nullable|max:15'], ['resp_pan.regex' => 'PAN looks like ABCDE1234F.', 'resp_pin.regex' => 'Pincode is 6 digits.', 'resp_phone.regex' => 'Phone is 10 digits.']);
        if (!\App\Support\TdsFile::stateCode($v['resp_state'])) { return back()->withErrors(['State name not recognised: ' . $v['resp_state']])->withInput(); }
        $v['resp_pan'] = strtoupper($v['resp_pan']); $m = Session::get('merchant_id');
        $ex = DB::table('tds_return_details')->where('merchant_id', $m)->exists();
        if ($ex) { DB::table('tds_return_details')->where('merchant_id', $m)->update($v + ['updated_at' => now()]); }
        else { DB::table('tds_return_details')->insert($v + ['merchant_id' => $m, 'created_at' => now(), 'updated_at' => now()]); }
        return back()->with('success_msg', 'Return details saved.');
    }

    public function returnFile(Request $request)
    {
        [$cur] = $this->quarter($request);
        if (!$cur) { return back()->withErrors(['No quarter found.']); }
        $r = \App\Support\TdsFile::build($cur['fy'], $cur['q'], true);
        if (!$r['text']) { return back()->withErrors($r['issues']); }
        $e = \App\Support\FinancialYears::entity();
        return response($r['text'], 200, ['Content-Type' => 'text/plain', 'Content-Disposition' => 'attachment; filename="' . strtoupper($e->tan) . '_Form140_' . $cur['fy'] . '_Q' . $cur['q'] . '.txt"']);
    }

    public function save(Request $request)
    {
        $request->validate(['statement_id' => 'required|integer', 'for_month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'bsr_code' => ['nullable', 'regex:/^\d{7}$/'], 'challan_serial' => ['nullable', 'regex:/^\d{1,5}$/'],
            'interest' => 'nullable|numeric|min:0', 'fee' => 'nullable|numeric|min:0', 'note' => 'nullable|max:300'], ['bsr_code.regex' => 'The BSR code is 7 digits.', 'challan_serial.regex' => 'The challan serial number is up to 5 digits.']);
        try {
            TdsReturn::saveChallan($request->input('statement_id'), $request->input('for_month'), $request->input('bsr_code'), $request->input('challan_serial'), $request->input('interest'), $request->input('fee'), $request->input('note'));
        } catch (\Throwable $e) { return back()->withErrors([$e->getMessage()]); }
        return back()->with('success_msg', 'Challan details saved.');
    }

    public function csv(Request $request, $part)
    {
        abort_unless(in_array($part, ['challans', 'deductees']), 404);
        [$cur] = $this->quarter($request);
        abort_unless($cur, 404);
        [$from, $to] = TdsReturn::quarterRange($cur['fy'], $cur['q']);
        $f = fn($v) => number_format((float) $v, 2, '.', '');
        $rows = [];
        $chal = $this->challans($cur);
        if ($part === 'challans') {
            $rows[] = ['Deduction month', 'Date of deposit', 'BSR code', 'Challan serial no', 'TDS deposited', 'Interest', 'Fee', 'Total'];
            foreach ($chal as $c) { $t = (float) $c->debit; $rows[] = [$c->for_month, date('d-m-Y', strtotime($c->st_date)), $c->bsr_code, $c->challan_serial, $f($t), $f($c->interest), $f($c->fee), $f($t + $c->interest + $c->fee)]; }
        } else {
            $rows[] = ['Deductee name', 'PAN', 'Section', 'Date of payment/credit', 'Amount paid/credited', 'Date of deduction', 'Rate', 'TDS deducted', 'Challan BSR', 'Challan serial'];
            foreach (TdsReturn::deductions($from, $to) as $d) {
                $ym = date('Y-m', strtotime($d['date'])); $c = $chal->firstWhere('for_month', $ym);
                $rows[] = [$d['name'], $d['pan'], $d['section'], $d['credit_date'] ? date('d-m-Y', strtotime($d['credit_date'])) : '', $d['base'] !== null ? $f($d['base']) : '', date('d-m-Y', strtotime($d['date'])), $d['rate'], $f($d['tds']), $c->bsr_code ?? '', $c->challan_serial ?? ''];
            }
        }
        $h = fopen('php://temp', 'w+');
        foreach ($rows as $r) { fputcsv($h, array_map(fn($c) => (is_string($c) && preg_match('/^[=+@]/', $c)) ? "'" . $c : $c, $r)); }
        rewind($h); $csv = stream_get_contents($h); fclose($h);
        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="tds-' . $part . '-' . $cur['key'] . '.csv"']);
    }

    /** Compares an uploaded 26AS / AIS / TRACES list (CSV) with the books for the chosen quarter. */
    public function reconcile(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);
        [$cur] = $this->quarter($request);
        if (!$cur) { return back()->withErrors(['Choose a quarter first.']); }
        [$from, $to] = TdsReturn::quarterRange($cur['fy'], $cur['q']);
        try { $rows = \App\Support\TdsChecks::reconcile($request->file('file')->getRealPath(), $from, $to); }
        catch (\Throwable $e) { return back()->withErrors([$e->getMessage()]); }
        return redirect('merchant/tds?tab=checks&q=' . $cur['key'])->with('tds_recon', $rows);
    }

    /** A Form 16A style certificate for each supplier in the quarter, laid out for printing or Save as PDF. */
    public function certificate(Request $request)
    {
        [$cur] = $this->quarter($request);
        abort_unless($cur, 404);
        [$from, $to] = TdsReturn::quarterRange($cur['fy'], $cur['q']);
        $chal = $this->challans($cur);
        $groups = [];
        foreach (TdsReturn::deductions($from, $to) as $d) {
            $k = $d['pan'] !== '' ? $d['pan'] : 'name:' . $d['name'];
            if ($request->filled('pan') && $d['pan'] !== strtoupper($request->input('pan'))) { continue; }
            $groups[$k]['name'] = $d['name']; $groups[$k]['pan'] = $d['pan']; $groups[$k]['rows'][] = $d;
        }
        return view('tds.certificate', ['groups' => $groups, 'cur' => $cur, 'chal' => $chal, 'entity' => \App\Support\FinancialYears::entity(), 'form' => TdsReturn::formName($cur['fy'])]);
    }

    /** Saves a supplier's TDS position from the pop-up on a bill: applicable or not, section, rate (20% unless chosen otherwise) and PAN. */
    public function party(Request $request, $id)
    {
        $request->validate(['applicable' => 'required|in:0,1', 'rate' => 'required|numeric|min:0|max:30', 'section' => 'nullable|max:12', 'pan' => ['nullable', 'regex:/^[A-Za-z]{5}[0-9]{4}[A-Za-z]$/']],
            ['pan.regex' => 'A PAN looks like ABCDE1234F.']);
        $p = DB::table('customer')->where('id', $id)->where('merchant', Session::get('merchant_id'))->first();
        abort_unless($p, 404);
        $data = ['tds_status' => (int) $request->input('applicable'), 'tds_rate' => (string) ((float) $request->input('rate') + 0), 'tds_section' => $request->input('section') ?: null, 'tds_asked' => 1];
        if ($request->filled('pan')) { $data['pan'] = strtoupper($request->input('pan')); }
        if ($data['tds_status'] === 1 && empty($data['tds_section'])) { return back()->withErrors(['Choose the section when TDS applies.']); }
        DB::table('customer')->where('id', $id)->update($data);
        return back()->with('success_msg', 'TDS details saved for ' . ($p->display_name ?: $p->first_name) . '.');
    }
}
