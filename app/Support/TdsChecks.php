<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * Checks on TDS that the return itself does not show:
 *   1. annual limits: tax is deducted only once a supplier's payments in the year cross the limit for the section;
 *   2. deductions without a valid PAN, which are to be at 20% or the normal rate, whichever is higher;
 *   3. a comparison of what the books say was deducted with a PAN-wise list taken from Form 26AS / AIS / TRACES.
 * The limits are the ones in force as far as we know. They are shown on screen so the accountant can confirm them.
 */
class TdsChecks
{
    /** section => [label, yearly limit]. For 194C the single-payment limit (30,000) is not tracked: only the yearly one (1,00,000). */
    const LIMITS = [
        '194C' => ['Contractors', 100000],
        '194J' => ['Professional / technical fees', 50000],
        '194H' => ['Commission or brokerage', 20000],
        '194I' => ['Rent', 600000],
        '194A' => ['Interest (other than on securities)', 10000],
        '194Q' => ['Purchase of goods (above 50 lakh)', 5000000],
    ];

    public static function fyRange($fyStart) { return [$fyStart . '-04-01', ($fyStart + 1) . '-03-31']; }

    public static function limitFor($section)
    {
        $s = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $section));
        foreach (self::LIMITS as $k => $v) { if (strpos($s, $k) === 0) { return [$k, $v[1]]; } }
        return [null, null];
    }

    /** One row per supplier who has a TDS section: billed in the year, the limit, what was deducted, and what to do. */
    public static function annual($fyStart)
    {
        $m = Session::get('merchant_id');
        [$from, $to] = self::fyRange($fyStart);
        $parties = DB::table('customer')->where('merchant', $m)->where('type', 4)->where('tds_status', 1)->get();
        $billed = DB::table('billing_docs')->where('merchant_id', $m)->where('kind', 'purchase')->whereIn('status', ['open', 'part', 'paid'])
            ->whereBetween('doc_date', [$from, $to])->groupBy('party_id')->selectRaw('party_id, SUM(subtotal) t')->pluck('t', 'party_id');
        $net = DB::table('billing_docs')->where('merchant_id', $m)->where('kind', 'debit')->whereIn('status', ['paid'])
            ->whereBetween('doc_date', [$from, $to])->groupBy('party_id')->selectRaw('party_id, SUM(subtotal) t')->pluck('t', 'party_id');
        $ded = [];
        foreach (TdsReturn::deductions($from, $to) as $d) { $k = $d['doc'] ? (int) $d['doc']->party_id : 0; $ded[$k] = ($ded[$k] ?? 0) + $d['tds']; }
        $out = [];
        foreach ($parties as $p) {
            [$sec, $lim] = self::limitFor($p->tds_section);
            $b = round((float) ($billed[$p->id] ?? 0) - (float) ($net[$p->id] ?? 0), 2);
            $d = round((float) ($ded[$p->id] ?? 0), 2);
            if ($b <= 0 && $d <= 0) { continue; }
            $name = $p->display_name ?: trim($p->first_name . ' ' . $p->last_name);
            if (!$sec) { $status = 'No section set: cannot check'; $level = 'warn'; }
            elseif ($b > $lim && $d <= 0) { $status = 'Over the limit but nothing deducted'; $level = 'bad'; }
            elseif ($b <= $lim && $d > 0) { $status = 'Deducted although under the limit'; $level = 'warn'; }
            elseif ($b > $lim) { $status = 'Over the limit, tax deducted'; $level = 'ok'; }
            else { $status = 'Under the limit'; $level = 'ok'; }
            $out[] = ['party' => $name, 'pan' => strtoupper(trim((string) $p->pan)), 'section' => $p->tds_section, 'limit' => $lim, 'billed' => $b, 'deducted' => $d, 'status' => $status, 'level' => $level];
        }
        usort($out, fn($a, $b) => [$a['level'] === 'ok', $a['party']] <=> [$b['level'] === 'ok', $b['party']]);
        return $out;
    }

    /** Deductions in the range for a supplier without a valid PAN that were taken at less than 20%. */
    public static function noPan($from, $to)
    {
        $out = [];
        foreach (TdsReturn::deductions($from, $to) as $d) {
            if (!$d['doc']) { continue; }
            if (preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $d['pan'])) { continue; }
            if ($d['rate'] !== null && $d['rate'] >= 20) { continue; }
            $out[] = $d;
        }
        return $out;
    }

    /** The books' deductions for the range, added up PAN by PAN: [PAN => [name, tds]]. Deductions with no PAN go under "(no PAN)". */
    public static function byPan($from, $to)
    {
        $out = [];
        foreach (TdsReturn::deductions($from, $to) as $d) {
            $k = $d['pan'] !== '' ? $d['pan'] : '(no PAN)';
            $out[$k] = ['name' => $d['name'] ?: '(unknown)', 'tds' => round(($out[$k]['tds'] ?? 0) + $d['tds'], 2)];
        }
        return $out;
    }

    /**
     * Reads a CSV of the department's figures (any file that has a PAN column and a tax-deducted column) and compares it with the books.
     * Returns rows: PAN, name, books, department, difference. Throws if the columns cannot be found.
     */
    public static function reconcile($csvPath, $from, $to)
    {
        $h = fopen($csvPath, 'r');
        $head = null; $dept = [];
        while (($r = fgetcsv($h)) !== false) {
            if ($head === null) {
                $low = array_map(fn($c) => strtolower(trim((string) $c)), $r);
                $pan = null; $amt = null;
                foreach ($low as $i => $c) {
                    if ($pan === null && strpos($c, 'pan') !== false) { $pan = $i; }
                    if ($amt === null && (strpos($c, 'tax deducted') !== false || strpos($c, 'tds') !== false || strpos($c, 'tax deposited') !== false)) { $amt = $i; }
                }
                if ($amt === null) { foreach ($low as $i => $c) { if (strpos($c, 'amount') !== false) { $amt = $i; break; } } }
                if ($pan === null || $amt === null) { continue; }   // keep looking for the header row
                $head = [$pan, $amt]; continue;
            }
            $p = strtoupper(trim((string) ($r[$head[0]] ?? ''))); $v = (float) str_replace([',', ' '], '', (string) ($r[$head[1]] ?? 0));
            if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $p)) { continue; }
            $dept[$p] = round(($dept[$p] ?? 0) + $v, 2);
        }
        fclose($h);
        if ($head === null) { throw new \RuntimeException('Could not find a PAN column and a tax-deducted column in that file. Save the 26AS/AIS data as CSV with a header row.'); }
        $books = self::byPan($from, $to);
        $rows = [];
        foreach (array_unique(array_merge(array_keys($books), array_keys($dept))) as $p) {
            $b = $books[$p]['tds'] ?? 0.0; $d = $dept[$p] ?? 0.0;
            $rows[] = ['pan' => $p, 'name' => $books[$p]['name'] ?? '', 'books' => $b, 'dept' => $d, 'diff' => round($b - $d, 2)];
        }
        usort($rows, fn($a, $b) => abs($b['diff']) <=> abs($a['diff']));
        return $rows;
    }

    /** Normal rate (%) for a section when the supplier has none set. Only sections with a single usual rate are listed. */
    const DEFAULT_RATES = ['194J' => 10, '194H' => 2, '194I' => 10, '194A' => 10, '194Q' => 0.1];

    /**
     * The tax to deduct on a bill or invoice, worked out from the supplier's section and rate. Returns null when TDS does not apply.
     *   Purchase bills: rate on the year's bills before GST for the supplier, once the yearly limit is crossed, less tax already deducted
     *   from the supplier this year (so a bill that takes the supplier over the limit catches up on the earlier ones). 20% if there is no valid PAN.
     *   Sales invoices (a customer deducting from us): the customer's rate on this invoice before GST, less what is already taken on it.
     * Returns ['rate', 'amount', 'note'].
     */
    public static function suggest($doc, $party)
    {
        if (!$party || (int) $party->tds_status !== 1) { return null; }
        [$sec, $limit] = self::limitFor($party->tds_section);
        $rate = is_numeric($party->tds_rate) && (float) $party->tds_rate > 0 ? (float) $party->tds_rate : ($sec && isset(self::DEFAULT_RATES[$sec]) ? (float) self::DEFAULT_RATES[$sec] : 0.0);
        if ($rate <= 0) { return null; }
        $note = '';
        if ($doc->kind === 'purchase' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', strtoupper(trim((string) $party->pan))) && $rate < 20) { $rate = 20.0; $note = ' No valid PAN, so the rate is 20%.'; }
        $m = Session::get('merchant_id');
        $already = (float) DB::table('payment_notes')->where('doc_id', $doc->id)->whereNotIn('status', ['reversed', 'dishonoured'])->sum('tds_amount')
            + (float) DB::table('billing_settlements')->where('doc_id', $doc->id)->where('method', 'tds')->whereNull('reversed_at')->sum('amount');
        if ($doc->kind !== 'purchase') {
            return ['rate' => $rate, 'amount' => max(0, round($doc->subtotal * $rate / 100 - $already, 2)), 'note' => $note];
        }
        $fy = TdsReturn::quarterOf($doc->doc_date)[0];
        [$from, $to] = self::fyRange($fy);
        $billed = (float) DB::table('billing_docs')->where('merchant_id', $m)->where('kind', 'purchase')->where('party_id', $doc->party_id)->whereIn('status', ['open', 'part', 'paid'])
            ->whereBetween('doc_date', [$from, $doc->doc_date])->where('id', '<=', $doc->id)->sum('subtotal');
        if ($limit && $billed <= $limit) {
            return ['rate' => $rate, 'amount' => 0.0, 'note' => ' Bills from this supplier this year (' . number_format($billed, 2) . ') are within the ' . number_format($limit) . ' limit for ' . $sec . ', so no TDS yet.'];
        }
        $deducted = 0.0;
        foreach (TdsReturn::deductions($from, $to) as $d) { if ($d['doc'] && (int) $d['doc']->party_id === (int) $doc->party_id) { $deducted += $d['tds']; } }
        return ['rate' => $rate, 'amount' => max(0, round($billed * $rate / 100 - $deducted, 2)), 'note' => $note . ($deducted > 0 || $billed > $doc->subtotal ? ' Worked on ' . number_format($billed, 2) . ' billed this year, less ' . number_format($deducted, 2) . ' already deducted.' : '')];
    }
}
