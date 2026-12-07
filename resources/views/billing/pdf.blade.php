<!doctype html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#111}h1{font-size:18px;margin:0}table{border-collapse:collapse;width:100%}th,td{border:1px solid #666;padding:4px 5px;vertical-align:top}th{background:#eef2ee;text-align:left}.n{text-align:right}.nb td,.nb th{border:0;padding:1px 0}.sm{font-size:9px;color:#444}.void{color:#b00020;font-size:20px;font-weight:bold}
</style></head><body>
@php
 $titles=['sales'=>'TAX INVOICE','credit'=>'CREDIT NOTE','debit'=>'DEBIT NOTE']; $isInv=$doc->kind==='sales';
 $m=fn($v)=>number_format((float)$v,2);
@endphp
<table class="nb"><tr><td style="width:60%"><h1>{{ $entity->name ?? '' }}</h1>{{ $entity->address ?? '' }}@if(!empty($entity->city)), {{ $entity->city }}@endif @if(!empty($entity->pincode)) {{ $entity->pincode }}@endif<br>@if(!empty($entity->state)){{ $entity->state }} &middot; @endif GSTIN {{ $entity->gst_number ?? '-' }}<br>{{ $entity->mobile ?? '' }} {{ $entity->email ?? '' }}</td>
<td class="n"><h1>{{ $titles[$doc->kind] ?? 'DOCUMENT' }}</h1>No. <b>{{ $doc->number }}</b><br>Date {{ date('d/m/Y', strtotime($doc->doc_date)) }}@if($isInv && $doc->due_date)<br>Due {{ date('d/m/Y', strtotime($doc->due_date)) }}@endif @if($orig)<br>Against {{ $orig->number }}@endif @if($doc->status==='void')<div class="void">VOID</div>@endif</td></tr></table>
<hr>
<table class="nb"><tr><td><b>{{ $doc->kind==='debit' ? 'Supplier' : 'Bill to' }}</b><br>{{ $doc->party_name }}<br>{{ $party->billing_street ?? '' }} {{ $party->billing_city ?? '' }}<br>{{ $party->billing_state ?? '' }}@if(!empty($party->gst)) &middot; GSTIN {{ $party->gst }}@endif</td><td class="n">@if($doc->reference)Reference {{ $doc->reference }}<br>@endif Supply: {{ $doc->supply==='inter' ? 'Inter-state (IGST)' : 'Intra-state (CGST + SGST)' }}</td></tr></table>
<br>
<table><thead><tr><th>#</th><th>Description</th><th>HSN/SAC</th><th class="n">Qty</th><th class="n">Rate</th><th class="n">GST %</th><th class="n">Amount</th></tr></thead><tbody>
@foreach($lines as $i=>$l)<tr><td>{{ $i+1 }}</td><td>{{ $l->description }}</td><td>{{ $l->hsn }}</td><td class="n">{{ rtrim(rtrim($l->qty,'0'),'.') }}</td><td class="n">{{ $m($l->rate) }}</td><td class="n">{{ rtrim(rtrim($l->tax_rate,'0'),'.') }}</td><td class="n">{{ $m($l->amount) }}</td></tr>@endforeach
<tr><td colspan="6" class="n">Total before tax</td><td class="n">{{ $m($doc->subtotal) }}</td></tr>
@if($doc->igst>0)<tr><td colspan="6" class="n">IGST</td><td class="n">{{ $m($doc->igst) }}</td></tr>@else<tr><td colspan="6" class="n">CGST</td><td class="n">{{ $m($doc->cgst) }}</td></tr><tr><td colspan="6" class="n">SGST</td><td class="n">{{ $m($doc->sgst) }}</td></tr>@endif
<tr><td colspan="6" class="n"><b>Total</b></td><td class="n"><b>{{ $m($doc->total) }}</b></td></tr></tbody></table>
<p><b>{{ $words }}</b></p>
@if($doc->notes)<p>Notes: {{ $doc->notes }}</p>@endif
<p class="sm">This is a computer-generated document.</p>
</body></html>
