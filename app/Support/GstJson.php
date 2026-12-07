<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * Builds the JSON files that the GST portal accepts for upload (GSTR-1 and GSTR-3B), from the same figures as the on-screen working papers.
 * The GSTN does not publish an official schema, so the layout follows the offline tool and what the portal has accepted; the portal shows
 * any error when the file is uploaded, and nothing is filed until the user submits there.
 * Each builder returns [json array, warnings].
 */
class GstJson
{
    private static function period($ym) { return substr($ym, 5, 2) . substr($ym, 0, 4); }
    private static function r($v) { return round((float) $v, 2); }
    private static function dt($d) { return date('d-m-Y', strtotime($d)); }

    public static function gstin()
    {
        $e = FinancialYears::entity();
        $g = $e ? TaxId::clean($e->gst_number) : '';
        if (!$g || !TaxId::gstin($g)) { throw new \RuntimeException('Set a valid GSTIN under Company first.'); }
        return $g;
    }

    private static function items($rates)
    {
        $i = 0; $out = [];
        foreach ($rates as $x) {
            $out[] = ['num' => ++$i, 'itm_det' => ['rt' => $x['rate'], 'txval' => self::r($x['taxable']), 'iamt' => self::r($x['igst']), 'camt' => self::r($x['cgst']), 'samt' => self::r($x['sgst']), 'csamt' => 0]];
        }
        return $out;
    }

    private static function pos($row)
    {
        $c = !empty($row['gstin']) ? substr($row['gstin'], 0, 2) : StateCodes::code($row['pos'] ?? '');
        return $c;
    }

    public static function gstr1($ym)
    {
        $gstin = self::gstin();
        [$from, $to] = GstReports::range($ym);
        $g = GstReports::gstr1($ym);
        $warn = [];
        $own = substr($gstin, 0, 2);

        // B2B invoices, grouped by recipient
        $b2b = [];
        foreach ($g['b2b'] as $r) {
            $b2b[$r['gstin']]['ctin'] = $r['gstin'];
            $b2b[$r['gstin']]['inv'][] = ['inum' => $r['doc']->number, 'idt' => self::dt($r['doc']->doc_date), 'val' => self::r($r['doc']->total), 'pos' => self::pos($r) ?: $own,
                'rchrg' => 'N', 'inv_typ' => 'R', 'itms' => self::items($r['rates'])];
        }
        // B2C: large inter-state invoices one by one, the rest added up by place of supply and rate
        $b2cl = []; $b2cs = [];
        foreach ($g['b2c'] as $r) {
            $pos = self::pos($r);
            if (!$pos) { $warn[] = $r['doc']->number . ': the customer has no state, so the place of supply is taken as your own state (' . $own . ').'; $pos = $own; }
            if (!empty($r['large'])) {
                $b2cl[$pos]['pos'] = $pos;
                $b2cl[$pos]['inv'][] = ['inum' => $r['doc']->number, 'idt' => self::dt($r['doc']->doc_date), 'val' => self::r($r['doc']->total), 'itms' => self::items($r['rates'])];
                continue;
            }
            foreach ($r['rates'] as $x) {
                $inter = $pos !== $own;
                $k = $pos . '|' . $x['rate'] . '|' . ($inter ? 'INTER' : 'INTRA');
                $row = $b2cs[$k] ?? ['sply_ty' => $inter ? 'INTER' : 'INTRA', 'rt' => $x['rate'], 'typ' => 'OE', 'pos' => $pos, 'txval' => 0.0, 'iamt' => 0.0, 'camt' => 0.0, 'samt' => 0.0, 'csamt' => 0];
                $row['txval'] += $x['taxable']; $row['iamt'] += $x['igst']; $row['camt'] += $x['cgst']; $row['samt'] += $x['sgst'];
                $b2cs[$k] = $row;
            }
        }
        foreach ($b2cs as &$row) { foreach (['txval', 'iamt', 'camt', 'samt'] as $f) { $row[$f] = self::r($row[$f]); } if ($row['sply_ty'] === 'INTRA') { unset($row['iamt']); } else { unset($row['camt'], $row['samt']); } }
        unset($row);

        // credit notes: to registered customers under cdnr, to others under cdnur
        $cdnr = []; $cdnur = [];
        foreach ($g['cdn'] as $n) {
            $d = $n['doc'];
            $rates = [];
            foreach (DB::table('billing_doc_lines')->where('doc_id', $d->id)->get() as $l) {
                $t = GstReports::lineTax($l, $d->supply); $k = (string) (float) $l->tax_rate;
                $x = $rates[$k] ?? ['rate' => (float) $l->tax_rate, 'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
                $x['taxable'] += $l->amount; $x['igst'] += $t['igst']; $x['cgst'] += $t['cgst']; $x['sgst'] += $t['sgst']; $rates[$k] = $x;
            }
            $valid = $n['gstin'] !== '' && TaxId::gstin($n['gstin']);
            $pos = $valid ? substr($n['gstin'], 0, 2) : $own;
            $note = ['ntty' => 'C', 'nt_num' => $d->number, 'nt_dt' => self::dt($d->doc_date), 'val' => self::r($d->total), 'pos' => $pos, 'itms' => self::items(array_values($rates))];
            if ($valid) { $cdnr[$n['gstin']]['ctin'] = $n['gstin']; $cdnr[$n['gstin']]['nt'][] = $note + ['rchrg' => 'N', 'inv_typ' => 'R']; }
            else { $cdnur[] = ['typ' => 'B2CS'] + $note; }
        }

        // Table 12: HSN summary, split into supplies to registered and to other customers; credit notes taken off
        $isB2b = []; foreach ($g['b2b'] as $r) { $isB2b[$r['doc']->id] = true; }
        $hs = ['b2b' => [], 'b2c' => []];
        $docs = DB::table('billing_docs')->where('merchant_id', Session::get('merchant_id'))->whereIn('kind', ['sales', 'credit'])->whereIn('status', ['open', 'part', 'paid'])->whereBetween('doc_date', [$from, $to])->get();
        $b2bCustomers = [];
        foreach ($g['b2b'] as $r) { $b2bCustomers[$r['doc']->party_id] = true; }
        foreach ($docs as $d) {
            $seg = ($d->kind === 'sales' ? isset($isB2b[$d->id]) : isset($b2bCustomers[$d->party_id])) ? 'b2b' : 'b2c';
            $sign = $d->kind === 'credit' ? -1 : 1;
            // a credit note takes quantity off only when it returns goods at the original rate; a price reduction leaves the quantity as it was
            $origRates = $d->kind === 'credit' && $d->against_id ? DB::table('billing_doc_lines')->where('doc_id', $d->against_id)->get()->map(fn($o) => trim((string) $o->hsn) . '|' . round((float) $o->rate, 2))->all() : [];
            foreach (DB::table('billing_doc_lines')->where('doc_id', $d->id)->get() as $l) {
                $t = GstReports::lineTax($l, $d->supply);
                $code = trim((string) $l->hsn); $k = $code . '|' . (float) $l->tax_rate;
                $qtySign = ($d->kind === 'credit' && !in_array($code . '|' . round((float) $l->rate, 2), $origRates, true)) ? 0 : $sign;
                $h = $hs[$seg][$k] ?? ['hsn_sc' => $code, 'desc' => mb_substr((string) $l->description, 0, 30), 'uqc' => (strpos($code, '99') === 0) ? 'NA' : 'NOS', 'qty' => 0.0, 'rt' => (float) $l->tax_rate, 'txval' => 0.0, 'iamt' => 0.0, 'camt' => 0.0, 'samt' => 0.0, 'csamt' => 0, 'val' => 0.0];
                $h['qty'] += $qtySign * $l->qty; $h['txval'] += $sign * $l->amount; $h['val'] += $sign * ($l->amount + $t['igst'] + $t['cgst'] + $t['sgst']); $h['iamt'] += $sign * $t['igst']; $h['camt'] += $sign * $t['cgst']; $h['samt'] += $sign * $t['sgst'];
                $hs[$seg][$k] = $h;
            }
        }
        $hsn = [];
        foreach ($hs as $seg => $rows) {
            $i = 0; $list = [];
            foreach ($rows as $h) {
                if ($h['hsn_sc'] === '') { $warn[] = 'A line with no HSN/SAC ("' . $h['desc'] . '") is left out of Table 12. Add the code on the invoice.'; continue; }
                $service = strpos($h['hsn_sc'], '99') === 0;
                if ($service) { $h['qty'] = 0.0; }
                if (($h['qty'] <= 0 && !$service) || $h['txval'] <= 0) { $warn[] = 'HSN ' . $h['hsn_sc'] . ' nets to nil or less after credit notes, so it is left out of Table 12 (the portal rejects negative quantities).'; continue; }
                $list[] = ['num' => ++$i] + array_map(fn($v) => is_float($v) ? self::r($v) : $v, $h);
            }
            $hsn['hsn_' . $seg] = $list;
        }

        // Table 13: documents issued
        $nums = fn($kind) => DB::table('billing_docs')->where('merchant_id', Session::get('merchant_id'))->where('kind', $kind)->whereNotNull('number')->whereBetween('doc_date', [$from, $to])->orderBy('number')->get(['number', 'status']);
        $det = []; $i = 0;
        foreach (['sales' => 'Invoices for outward supply', 'credit' => 'Credit Note'] as $kind => $label) {
            $all = $nums($kind); if ($all->isEmpty()) { continue; }
            $cancel = $all->where('status', 'void')->count();
            $det[] = ['doc_num' => ++$i === 1 ? 1 : 5, 'doc_typ' => $label, 'docs' => [['num' => 1, 'from' => $all->first()->number, 'to' => $all->last()->number, 'totnum' => $all->count(), 'cancel' => $cancel, 'net_issue' => $all->count() - $cancel]]];
        }

        $json = ['gstin' => $gstin, 'fp' => self::period($ym)];
        if ($b2b) { $json['b2b'] = array_values($b2b); }
        if ($b2cl) { $json['b2cl'] = array_values($b2cl); }
        if ($b2cs) { $json['b2cs'] = array_values($b2cs); }
        if ($cdnr) { $json['cdnr'] = array_values($cdnr); }
        if ($cdnur) { $json['cdnur'] = $cdnur; }
        if (!$hsn['hsn_b2c']) { unset($hsn['hsn_b2c']); }
        $json['hsn'] = $hsn;   // the community-documented schema lists hsn and doc_issue as required
        $json['doc_issue'] = ['doc_det' => $det];
        return [$json, array_values(array_unique($warn))];
    }

    public static function gstr3b($ym)
    {
        $gstin = self::gstin();
        $d = GstReports::gstr3b($ym);
        $z = ['iamt' => 0, 'camt' => 0, 'samt' => 0, 'csamt' => 0];
        $tax = fn($x) => ['iamt' => self::r($x['igst']), 'camt' => self::r($x['cgst']), 'samt' => self::r($x['sgst']), 'csamt' => 0];
        $itc = $tax($d['itc']);
        $json = [
            'gstin' => $gstin, 'ret_period' => self::period($ym),
            'sup_details' => [
                'osup_det' => ['txval' => self::r($d['out']['taxable'])] + $tax($d['out']),
                'osup_zero' => ['txval' => 0, 'iamt' => 0, 'csamt' => 0],
                'osup_nil_exmp' => ['txval' => self::r($d['nil'])],
                'isup_rev' => ['txval' => 0] + $z,
                'osup_nongst' => ['txval' => 0],
            ],
            'inter_sup' => ['unreg_details' => [], 'comp_details' => [], 'uin_details' => []],
            'itc_elg' => [
                'itc_avl' => [['ty' => 'IMPG'] + $z, ['ty' => 'IMPS'] + $z, ['ty' => 'ISRC'] + $z, ['ty' => 'ISD'] + $z, ['ty' => 'OTH'] + $itc],
                'itc_rev' => [['ty' => 'RUL'] + $z, ['ty' => 'OTH'] + $z],
                'itc_net' => $itc,
                'itc_inelg' => [['ty' => 'RUL'] + $z, ['ty' => 'OTH'] + $z],
            ],
            'inward_sup' => ['isup_details' => [['ty' => 'GST', 'inter' => 0, 'intra' => 0], ['ty' => 'NONGST', 'inter' => 0, 'intra' => 0]]],
            'intr_ltfee' => ['intr_details' => $z],
        ];
        $warn = ['Inter-state supplies to unregistered customers (table 3.2), exports, reverse charge and inward exempt supplies are left at nil: fill them on the portal if you have any.',
            'ITC is taken from your purchase bills, all as "all other ITC". Compare it with GSTR-2B on the portal before filing.'];
        return [$json, $warn];
    }
}
