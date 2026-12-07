<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * The quarterly return file for non-salary TDS under the Income-tax Act 2025: Form 140, file type NS1, version 1.1 of the department's
 * prescribed format (tax year 2026-27 onwards). A plain-text file, fields separated by ^, one record per line:
 *   FH file header (18 fields) / BH batch header (72) / CD challan detail (30) / DD deductee detail (45).
 * Built from the TDS Payable ledger, the challan details entered on the TDS screen, the company record and the "return details".
 * The file is checked by the department's File Validation Utility before it can be uploaded; build() lists what is missing first.
 */
class TdsFile
{
    /** Annexure 1 state codes for the return (these differ from the GST state codes). */
    const STATES = ['ANDAMAN AND NICOBAR ISLANDS' => '01', 'ANDHRA PRADESH' => '02', 'ARUNACHAL PRADESH' => '03', 'ASSAM' => '04', 'BIHAR' => '05', 'CHANDIGARH' => '06',
        'DADRA AND NAGAR HAVELI AND DAMAN AND DIU' => '07', 'DELHI' => '09', 'GOA' => '10', 'GUJARAT' => '11', 'HARYANA' => '12', 'HIMACHAL PRADESH' => '13', 'JAMMU AND KASHMIR' => '14',
        'KARNATAKA' => '15', 'KERALA' => '16', 'LAKSHADWEEP' => '17', 'MADHYA PRADESH' => '18', 'MAHARASHTRA' => '19', 'MANIPUR' => '20', 'MEGHALAYA' => '21', 'MIZORAM' => '22',
        'NAGALAND' => '23', 'ODISHA' => '24', 'PUDUCHERRY' => '25', 'PUNJAB' => '26', 'RAJASTHAN' => '27', 'SIKKIM' => '28', 'TAMIL NADU' => '29', 'TRIPURA' => '30',
        'UTTAR PRADESH' => '31', 'WEST BENGAL' => '32', 'CHHATTISGARH' => '33', 'UTTARAKHAND' => '34', 'JHARKHAND' => '35', 'TELANGANA' => '36', 'LADAKH' => '37'];

    public static function stateCode($name)
    {
        $n = strtoupper(trim(str_replace('&', 'AND', (string) $name)));
        $n = ['PONDICHERRY' => 'PUDUCHERRY', 'LAKSHWADEEP' => 'LAKSHADWEEP', 'DADRA AND NAGAR HAVELI' => 'DADRA AND NAGAR HAVELI AND DAMAN AND DIU', 'DAMAN AND DIU' => 'DADRA AND NAGAR HAVELI AND DAMAN AND DIU'][$n] ?? $n;
        return self::STATES[$n] ?? null;
    }

    public static function details()
    {
        return DB::table('tds_return_details')->where('merchant_id', Session::get('merchant_id'))->first();
    }

    /**
     * Section code for the return (Annexure 2) from the section FNA holds on the supplier, which is the old-Act number, plus the rate and PAN
     * to tell the variants apart. Returns [code, note] or [null, reason].
     */
    public static function sectionCode($section, $rate, $pan)
    {
        $s = TdsChecks::limitFor($section)[0];
        $r = $rate === null ? null : round((float) $rate, 2);
        switch ($s) {
            case '194C': $c = in_array(substr($pan, 3, 1), ['P', 'H'], true) ? '1023' : '1024'; return [$c, '194C to ' . $c . ($c === '1023' ? ' (individual or HUF)' : ' (others)')];
            case '194J': $c = $r !== null && abs($r - 2) < 0.01 ? '1026' : '1027'; return [$c, '194J to ' . $c . ($c === '1026' ? ' (technical services, 2%)' : ' (professional fees)')];
            case '194H': return ['1006', '194H to 1006 (commission or brokerage, others)'];
            case '194I': $c = $r !== null && abs($r - 2) < 0.01 ? '1008' : '1009'; return [$c, '194I to ' . $c . ($c === '1008' ? ' (rent on machinery, 2%)' : ' (rent on land or building)')];
            case '194A': return ['1022', '194A to 1022 (interest other than on securities)'];
            case '194Q': return ['1031', '194Q to 1031 (purchase of goods)'];
        }
        return [null, 'No section code for "' . $section . '"'];
    }

    private static function ascii($v, $max)
    {
        $v = str_replace('^', ' ', (string) $v);
        $v = preg_replace('/[^\x20-\x7E]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $v) ?: '');
        return substr(trim(preg_replace('/\s+/', ' ', $v)), 0, $max);
    }

    private static function lines($address, $count = 5)
    {
        $w = wordwrap(self::ascii($address, 125), 25, "\n", true);
        $parts = $w === '' ? [] : explode("\n", $w);
        return array_pad(array_slice($parts, 0, $count), $count, '');
    }

    private static function d($date) { return date('dmY', strtotime($date)); }
    private static function m($v) { return number_format((float) $v, 2, '.', ''); }

    private static function rec($n, array $f)
    {
        $out = array_fill(1, $n, '');
        foreach ($f as $i => $v) { $out[$i] = (string) $v; }
        return implode('^', $out);
    }

    /** Returns ['text' => file contents or null, 'issues' => [blocking problems], 'notes' => [...], 'summary' => [...]]. */
    public static function build($fyStart, $q, $bump = false)
    {
        $issues = []; $notes = [];
        if ($fyStart < 2026) { return ['text' => null, 'issues' => ['Form 140 applies to deductions on or after 1 April 2026. Earlier quarters are filed in the old Form 26Q format, which this does not produce.'], 'notes' => [], 'summary' => []]; }
        $m = Session::get('merchant_id');
        $e = FinancialYears::entity(); $rd = self::details();
        [$from, $to] = TdsReturn::quarterRange($fyStart, $q);
        if (!$e) { $issues[] = 'Set up the company first.'; return ['text' => null, 'issues' => $issues, 'notes' => [], 'summary' => []]; }

        // deductor
        $tan = strtoupper(trim((string) ($e->tan ?? '')));
        if (!preg_match('/^[A-Z]{4}[0-9]{5}[A-Z]$/', $tan)) { $issues[] = 'The company TAN is missing or not valid (Company screen).'; }
        $pan = strtoupper(trim((string) ($e->pan ?? ''))) ?: (!empty($e->gst_number) ? substr($e->gst_number, 2, 10) : '');
        if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) { $issues[] = 'The company PAN is missing or not valid (Company screen).'; }
        $addr = self::lines($e->address . (empty($e->city) ? '' : ', ' . $e->city));
        if ($addr[0] === '') { $issues[] = 'The company address is missing.'; }
        $st = self::stateCode($e->state); if (!$st) { $issues[] = 'The company state "' . $e->state . '" has no return state code.'; }
        if (!preg_match('/^\d{6}$/', (string) $e->pincode)) { $issues[] = 'The company pincode must be 6 digits.'; }
        if (!filter_var($e->email, FILTER_VALIDATE_EMAIL)) { $issues[] = 'The company email is not valid.'; }
        $phone = substr(preg_replace('/\D/', '', (string) $e->mobile), -10); if (strlen($phone) < 10) { $issues[] = 'The company phone must have 10 digits.'; }
        // person responsible
        if (!$rd || !$rd->resp_name || !$rd->resp_designation || !$rd->resp_pan || !$rd->resp_address || !self::stateCode($rd->resp_state) || !preg_match('/^\d{6}$/', (string) $rd->resp_pin) || !$rd->resp_email || strlen(preg_replace('/\D/', '', (string) $rd->resp_phone)) < 10) {
            $issues[] = 'Fill in the return details (person responsible for deduction) below.';
        } elseif (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', strtoupper($rd->resp_pan))) { $issues[] = 'The PAN of the person responsible is not valid.'; }

        // deductions and challans
        $ded = TdsReturn::deductions($from, $to);
        if (!$ded) { $issues[] = 'No TDS was deducted in this quarter: the department accepts a regular statement only with at least one deductee.'; }
        $months = [date('Y-m', strtotime($from)), date('Y-m', strtotime($from . ' +1 month')), date('Y-m', strtotime($from . ' +2 months'))];
        $chal = DB::table('tds_challans as c')->join('statement as s', 's.id', '=', 'c.statement_id')->where('c.merchant_id', $m)->whereIn('c.for_month', $months)
            ->orderBy('c.for_month')->orderBy('s.st_date')->orderBy('s.id')->get(['c.*', 's.st_date', 's.debit']);
        $challans = [];
        foreach ($chal as $c) {
            $tax = round((float) $c->debit, 2);
            if (!preg_match('/^\d{7}$/', (string) $c->bsr_code)) { $issues[] = 'Challan of ' . date('d/m/Y', strtotime($c->st_date)) . ': BSR code (7 digits) is missing.'; }
            if (!preg_match('/^\d{1,5}$/', (string) $c->challan_serial)) { $issues[] = 'Challan of ' . date('d/m/Y', strtotime($c->st_date)) . ': challan serial number is missing.'; }
            foreach (['tax' => $tax, 'interest' => (float) $c->interest, 'fee' => (float) $c->fee] as $k => $v) { if (abs($v - round($v)) > 0.001) { $issues[] = 'Challan of ' . date('d/m/Y', strtotime($c->st_date)) . ': the ' . $k . ' must be in whole rupees for the return.'; } }
            $challans[] = ['c' => $c, 'month' => $c->for_month, 'tax' => round($tax), 'interest' => round((float) $c->interest), 'fee' => round((float) $c->fee), 'left' => $tax, 'dd' => []];
        }
        // each deduction is tied to the challans of its month, in order
        $dds = [];
        foreach ($ded as $d) {
            $ym = date('Y-m', strtotime($d['date']));
            $label = ($d['name'] ?: 'Unknown deductee') . ' (' . $d['voucher_no'] . ')';
            if (!$d['doc']) { $issues[] = $label . ': not linked to a bill, so the deductee is unknown.'; continue; }
            $pn = $d['pan']; $pok = (bool) preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pn);
            [$code, $why] = self::sectionCode($d['section'], $d['rate'], $pn);
            if (!$code) { $issues[] = $label . ': ' . $why . '.'; }
            if (!$d['rate']) { $issues[] = $label . ': the rate is missing, so the amount paid cannot be worked out.'; }
            $flag = '';
            if (!$pok) { if ($d['rate'] !== null && $d['rate'] >= 20) { $flag = 'C'; $pn = 'PANNOTAVBL'; } else { $issues[] = $label . ': no valid PAN and the rate is below 20%.'; } }
            if (!$d['credit_date'] || $d['credit_date'] < $from || $d['credit_date'] > $to) { $issues[] = $label . ': the bill date ' . ($d['credit_date'] ? date('d/m/Y', strtotime($d['credit_date'])) : '') . ' is outside the quarter. The return needs the date of payment or credit inside the quarter.'; }
            if ($d['date'] > date('Y-m-d')) { $issues[] = $label . ': dates in the future are not allowed.'; }
            $need = $d['tds']; $got = 0.0; $ref = null;
            foreach ($challans as $i => &$ch) {
                if ($ch['month'] !== $ym || $ch['left'] < 0.005) { continue; }
                $take = min($ch['left'], $need - $got); $ch['left'] = round($ch['left'] - $take, 2); $got = round($got + $take, 2);
                if ($ref === null) { $ref = $i; }
                $ch['dd'][] = count($dds);
                if ($got >= $need - 0.005) { break; }
            }
            unset($ch);
            if ($got < $need - 0.005) { $issues[] = $label . ': tax deducted ' . self::m($need) . ' in ' . date('F Y', strtotime($ym . '-01')) . ' but challans for that month cover only ' . self::m($got) . '. Add the challan details on the Deposits tab.'; }
            $dds[] = ['d' => $d, 'code' => $code, 'pan' => $pn, 'flag' => $flag, 'ref' => $ref, 'got' => $got];
        }
        foreach ($challans as $ch) { if ($ch['left'] > 0.5) { $notes[] = 'Challan of ' . date('d/m/Y', strtotime($ch['c']->st_date)) . ' (' . date('M Y', strtotime($ch['month'] . '-01')) . '): ' . self::m($ch['left']) . ' of the deposit is not matched to any deductee.'; } }
        if ($issues) { return ['text' => null, 'issues' => array_values(array_unique($issues)), 'notes' => $notes, 'summary' => ['deductees' => count($dds), 'challans' => count($challans)]]; }

        // number the records
        $line = 0; $out = [];
        $seq = (int) ($rd->file_seq ?? 0) + 1;
        if ($bump) { DB::table('tds_return_details')->where('merchant_id', $m)->update(['file_seq' => $seq, 'updated_at' => now()]); }
        $sumF = 0.0; foreach ($challans as $ch) { $sumF += $ch['tax'] + $ch['interest'] + $ch['fee']; }
        $out[] = self::rec(18, [1 => ++$line, 2 => 'FH', 3 => 'NS1', 4 => 'R', 5 => date('dmY'), 6 => $seq, 7 => 'D', 8 => $tan, 9 => 1, 10 => 'FNA Accounting']);
        $ay = ($fyStart + 1) . substr((string) ($fyStart + 2), -2);
        $bh = [1 => ++$line, 2 => 'BH', 3 => 1, 4 => count($challans), 5 => '140', 13 => $tan, 15 => $pan, 16 => $ay, 17 => $fyStart . substr((string) ($fyStart + 1), -2), 18 => 'Q' . $q,
            19 => self::ascii($e->name, 75), 20 => 'INDIA', 21 => $addr[0], 22 => $addr[1], 23 => $addr[2], 24 => $addr[3], 25 => $addr[4], 26 => $st, 27 => $e->pincode, 28 => $e->email, 29 => 91, 30 => $phone,
            32 => $rd->deductor_type ?: 'K', 33 => self::ascii($rd->resp_name, 75), 34 => self::ascii($rd->resp_designation, 20)];
        $ra = self::lines($rd->resp_address);
        foreach ([35 => 0, 36 => 1, 37 => 2, 38 => 3, 39 => 4] as $fi => $li) { $bh[$fi] = $ra[$li]; }
        $bh += [40 => self::stateCode($rd->resp_state), 41 => $rd->resp_pin, 42 => $rd->resp_email, 43 => 'INDIA', 44 => 91, 45 => substr(preg_replace('/\D/', '', $rd->resp_phone), -10),
            47 => self::m($sumF), 52 => $rd->filed_earlier === 'Y' ? 'Y' : 'N', 59 => strtoupper($rd->resp_pan)];
        if ($rd->filed_earlier === 'Y' && $rd->prev_token) { $bh[9] = $rd->prev_token; }
        if (!empty($e->gst_number)) { $bh[69] = strtoupper($e->gst_number); }
        $out[] = self::rec(72, $bh);

        $ddNo = 0; $ddRecs = [];
        foreach ($challans as $ci => $ch) {
            $c = $ch['c'];
            $sumL = 0.0; foreach ($ch['dd'] as $di) { $sumL += min($dds[$di]['d']['tds'], $dds[$di]['got']); }
            $out[] = self::rec(30, [1 => ++$line, 2 => 'CD', 3 => 1, 4 => $ci + 1, 5 => count($ch['dd']), 6 => 'N', 8 => self::m($ch['tax']), 9 => self::m($ch['interest']), 10 => self::m($ch['fee']), 11 => '0.00',
                12 => self::m($ch['tax'] + $ch['interest'] + $ch['fee']), 13 => 'C', 15 => $c->bsr_code, 17 => $c->challan_serial, 19 => self::d($c->st_date), 21 => self::m($sumL), 22 => self::m($sumL),
                23 => '200', 24 => self::m($ch['interest']), 25 => '0.00']);
            foreach ($ch['dd'] as $di) {
                $x = $dds[$di]; $d = $x['d'];
                if ($x['ref'] !== $ci) { continue; }   // a deduction split over challans is written once, under its first challan
                $out[] = self::rec(45, [1 => ++$line, 2 => 'DD', 3 => 1, 4 => ++$ddNo, 5 => $ci + 1, 6 => 'O', 8 => $x['pan'], 9 => self::ascii($d['name'], 75), 15 => $x['code'], 18 => 'Y',
                    19 => self::d($d['credit_date']), 20 => self::m($d['base']), 24 => self::m($d['tds']), 25 => self::m($d['tds']), 27 => self::d($d['date']), 28 => number_format((float) $d['rate'], 4, '.', ''), 32 => $x['flag']]);
            }
        }
        return ['text' => implode("\r\n", $out) . "\r\n", 'issues' => [], 'notes' => $notes, 'summary' => ['deductees' => $ddNo, 'challans' => count($challans), 'tds' => $sumF, 'seq' => $seq]];
    }
}
