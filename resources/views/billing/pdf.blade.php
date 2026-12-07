<!doctype html><html><head><meta charset="utf-8"><style>
@page{margin:34px 40px}
body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#222}
.g{color:#1f5f3f;font-weight:bold}.n{text-align:right}.c{text-align:center}
.title{text-align:center;font-weight:bold;color:#1f5f3f;font-size:12px;padding-bottom:7px;border-bottom:3px solid #1f5f3f}
.tag{text-align:center;font-style:italic;color:#1f5f3f;padding:7px 0 12px;font-size:11.5px}
table{border-collapse:collapse;width:100%}
.box td{border:1px solid #9bb7a5;padding:9px 11px;vertical-align:top;line-height:1.65}
.box td.r{background:#eaf3ec}
.lines th{background:#1f5f3f;color:#fff;padding:9px 8px;text-align:left}
.lines td{border:1px solid #9bb7a5;padding:7px 8px;vertical-align:top}
.lines tr.tot td{background:#eaf3ec;color:#1f5f3f;font-weight:bold;border-color:#1f5f3f}
.words{border:1px solid #c9a227;background:#fbf3e4;padding:10px 11px;margin-top:16px;font-weight:bold;color:#1f5f3f}
.words span{color:#b8860b}
.foot td{vertical-align:top;padding-top:10px}
.sig{text-align:center;border-top:1px solid #444;margin-top:6px;padding-top:3px}
.void{color:#b00020;font-size:22px;font-weight:bold;text-align:center}
.sm{font-size:9px;color:#555;margin-top:14px}
</style></head><body>
@php
 $titles=['sales'=>'INVOICE','credit'=>'CREDIT NOTE','debit'=>'DEBIT NOTE'];
 $m=fn($v)=>number_format((float)$v,2);
 $pan = ($entity->pan ?? '') ?: (!empty($entity->gst_number) ? substr($entity->gst_number,2,10) : '-');
 $sig = null;
 if(!empty($entity->signature_file) && is_file(storage_path('app/signatures/'.$entity->signature_file))){
    $f = storage_path('app/signatures/'.$entity->signature_file);
    $sig = 'data:image/'.(substr($f,-3)==='png'?'png':'jpeg').';base64,'.base64_encode(file_get_contents($f));
 }
 $hasBank = !empty($entity->bank_name) || !empty($entity->bank_account);
@endphp
<div class="title">{{ $titles[$doc->kind] ?? 'DOCUMENT' }}</div>
@if(!empty($entity->tagline))<div class="tag">{{ $entity->tagline }}</div>@else<div style="height:12px"></div>@endif
@if($doc->status==='void')<div class="void">VOID</div>@endif
<table class="box"><tr>
<td style="width:50%">
 <div class="g">{{ $titles[$doc->kind] === 'INVOICE' ? 'Invoice' : ucwords(strtolower($titles[$doc->kind])) }} Details</div>
 <span class="g">{{ $doc->kind==='sales' ? 'Invoice' : 'Note' }} No:</span> <b>{{ $doc->number }}</b><br>
 <span class="g">Date:</span> {{ date('d.m.y', strtotime($doc->doc_date)) }}<br>
 @if($doc->kind==='sales' && $doc->due_date)<span class="g">Due:</span> {{ date('d.m.y', strtotime($doc->due_date)) }}<br>@endif
 @if($orig)<span class="g">Against:</span> {{ $orig->number }}<br>@endif
 <span class="g">Name:</span> <b>{{ $entity->name ?? '' }}</b><br>
 <span class="g">Address:</span> {{ $entity->address ?? '' }}@if(!empty($entity->city)), {{ $entity->city }}@endif @if(!empty($entity->pincode)) {{ $entity->pincode }}@endif<br>
 <span class="g">PAN No:</span> {{ $pan }}<br>
 <span class="g">GST No:</span> {{ $entity->gst_number ?: '-' }}
</td>
<td class="r" style="width:50%">
 <div class="g">{{ $doc->kind==='debit' ? 'Supplier' : 'Billed To' }}</div>
 <b>{{ $doc->party_name }}</b><br>
 {{ $party->billing_street ?? '' }}<br>{{ $party->billing_city ?? '' }}@if(!empty($party->billing_city)),@endif<br>
 {{ $party->billing_state ?? '' }}@if(!empty($party->billing_pincode)) - {{ $party->billing_pincode }}@endif<br><br>
 @if(!empty($party->gst))<span class="g">GST No: {{ $party->gst }}</span>@endif
 @if($doc->reference)<br><span class="g">Reference:</span> {{ $doc->reference }}@endif
</td></tr></table>
<br>
<table class="lines"><thead><tr><th style="width:36px" class="c">S. No</th><th>Description</th><th style="width:60px">HSN/SAC</th><th class="n" style="width:42px">Qty</th><th class="n" style="width:70px">Rate</th><th class="n" style="width:42px">GST %</th><th class="n" style="width:84px">Amount (INR)</th></tr></thead><tbody>
@foreach($lines as $i=>$l)<tr><td class="c">{{ $i+1 }}</td><td>{{ $l->description }}</td><td>{{ $l->hsn }}</td><td class="n">{{ rtrim(rtrim($l->qty,'0'),'.') }}</td><td class="n">{{ $m($l->rate) }}</td><td class="n">{{ rtrim(rtrim($l->tax_rate,'0'),'.') }}</td><td class="n">{{ $m($l->amount) }}</td></tr>@endforeach
<tr><td colspan="6" class="n">Total before tax</td><td class="n">{{ $m($doc->subtotal) }}</td></tr>
@if($doc->igst>0)<tr><td colspan="6" class="n">IGST</td><td class="n">{{ $m($doc->igst) }}</td></tr>@elseif($doc->cgst>0)<tr><td colspan="6" class="n">CGST</td><td class="n">{{ $m($doc->cgst) }}</td></tr><tr><td colspan="6" class="n">SGST</td><td class="n">{{ $m($doc->sgst) }}</td></tr>@endif
<tr class="tot"><td></td><td colspan="5" class="n">Total</td><td class="n">{{ $m($doc->total) }}</td></tr></tbody></table>
<div class="words"><span class="g">Total Value of {{ $doc->kind==='sales' ? 'Invoice' : 'Note' }}:</span> <span>{{ str_replace('Rupees','INR',$words) }}</span></div>
<table class="foot"><tr>
<td style="width:52%;border-right:1px solid #9bb7a5;padding-right:14px">
 @if($hasBank)<i>Please credit the above to my bank account<br>mentioned below under advice</i><br><br>
 <span class="g">Bank Details:</span> {{ $entity->bank_name }}<br>
 @if(!empty($entity->bank_account))<span class="g">Bank A/C:</span> {{ $entity->bank_account }}<br>@endif
 @if(!empty($entity->bank_ifsc))<span class="g">Bank IFSC:</span> {{ $entity->bank_ifsc }}<br>@endif
 @if(!empty($entity->bank_branch))<span class="g">Branch:</span> {{ $entity->bank_branch }}@endif
 @endif
</td>
<td style="padding-left:14px"><div style="height:70px;text-align:center">@if($sig)<img src="{{ $sig }}" style="height:66px">@endif</div><div class="sig">Authorised Signatory</div></td>
</tr></table>
@if($doc->notes)<p class="sm">Notes: {{ $doc->notes }}</p>@endif
</body></html>
