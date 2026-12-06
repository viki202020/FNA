<!doctype html><html><head><meta charset="utf-8"><title>TDS certificates {{ $cur['label'] }}</title>
<style>body{font:13px/1.45 Arial,sans-serif;color:#111;margin:0}.pg{padding:28px 36px;page-break-after:always}h2{margin:0 0 4px}table{border-collapse:collapse;width:100%;margin:8px 0}td,th{border:1px solid #444;padding:4px 6px;text-align:left}td.n,th.n{text-align:right}.sm{font-size:11px;color:#444}@media print{.noprint{display:none}}</style></head><body>
<div class="noprint" style="padding:10px 36px;background:#eef;border-bottom:1px solid #99c">Enter the deductor's TAN once below, then print (Ctrl+P) and choose Save as PDF. <input id="tan" placeholder="Deductor TAN" style="margin-left:8px" oninput="var v=this.value.toUpperCase();document.querySelectorAll('.tanv').forEach(function(e){e.textContent=v||'-'})"> <button onclick="window.print()">Print / Save as PDF</button></div>
@forelse($groups as $g)
@php $pan=$entity && $entity->gst_number ? substr($entity->gst_number,2,10) : ''; $tot=0; @endphp
<div class="pg">
<h2>Certificate of tax deducted at source</h2><div class="sm">Form 16A style statement for {{ $cur['label'] }}. The certificate on the TRACES portal is the official Form 16A; this one is the deductor's own record for the supplier.</div>
<table><tr><th>Deductor</th><th>Deductee</th></tr>
<tr><td>{{ $entity->name ?? '' }}<br>{{ $entity->address ?? '' }}<br>PAN {{ $pan ?: '-' }} &middot; TAN <span class="tanv">-</span></td><td>{{ $g['name'] }}<br>PAN {{ $g['pan'] ?: '(not available)' }}</td></tr></table>
<table><thead><tr><th>Date of credit</th><th>Section</th><th>Date of deduction</th><th class="n">Amount paid or credited</th><th class="n">Rate</th><th class="n">Tax deducted</th></tr></thead><tbody>
@foreach($g['rows'] as $d)@php $tot+=$d['tds']; @endphp<tr><td>{{ $d['credit_date'] ? date('d/m/Y', strtotime($d['credit_date'])) : '' }}</td><td>{{ $d['section'] }}</td><td>{{ date('d/m/Y', strtotime($d['date'])) }}</td><td class="n">{{ $d['base'] !== null ? number_format($d['base'],2) : '' }}</td><td class="n">{{ $d['rate'] }}</td><td class="n">{{ number_format($d['tds'],2) }}</td></tr>@endforeach
<tr><td colspan="5" style="text-align:right"><b>Total</b></td><td class="n"><b>{{ number_format($tot,2) }}</b></td></tr></tbody></table>
<b>Paid to the government</b>
<table><thead><tr><th>Month</th><th>Date of deposit</th><th>BSR code</th><th>Challan serial</th><th class="n">Tax deposited</th></tr></thead><tbody>
@foreach($chal as $c)<tr><td>{{ date('M Y', strtotime($c->for_month.'-01')) }}</td><td>{{ date('d/m/Y', strtotime($c->st_date)) }}</td><td>{{ $c->bsr_code }}</td><td>{{ $c->challan_serial }}</td><td class="n">{{ number_format((float)$c->debit,2) }}</td></tr>@endforeach</tbody></table>
<div class="sm">Challans shown are all those for the quarter's months; the deposit covers every supplier together.</div>
<p style="margin-top:40px">Authorised signatory ____________________</p></div>
@empty<div class="pg">No TDS deducted in this quarter.</div>@endforelse
</body></html>
