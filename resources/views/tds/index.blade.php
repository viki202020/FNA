@extends('layout.master')
@section('title', 'TDS return')
@section('sidebar')
   @parent
   @include('layout.sidebar')
@endsection
@section('contentbody')
@php $m = fn($v) => number_format($v, 2); $tabs = ['deposits' => 'Deposits and challans', 'return' => 'Quarterly return', 'checks' => 'Checks and 26AS']; @endphp
<style>.tdsx td.n,.tdsx th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}.tdsx input,.tdsx select{min-width:0}</style>
<h1 class="mb-1">TDS return</h1>
<div class="fna-radios mb-2">@foreach($tabs as $k=>$tt)<label class="{{ $k===$tab ? 'on' : '' }}"><a href="?tab={{ $k }}@if($cur)&q={{ $cur['key'] }}@endif" style="color:inherit;text-decoration:none">{{ $tt }}</a></label>@endforeach</div>
@if(session('success_msg'))<div class="alert alert-success" style="max-width:1100px">{{ session('success_msg') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" style="max-width:1100px">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

@if($tab==='checks')
<form method="get" style="margin:0 0 8px"><input type="hidden" name="tab" value="checks">@if($cur)<input type="hidden" name="q" value="{{ $cur['key'] }}">@endif
   <label style="display:inline-flex;gap:6px;align-items:center">Financial year <select name="fy" class="form-select" style="width:auto" onchange="this.form.submit()">@for($y=(int)date('Y');$y>=(int)date('Y')-4;$y--)<option value="{{ $y }}" @if($y==$fy) selected @endif>{{ $y }}-{{ substr($y+1,2) }}</option>@endfor</select></label></form>
<h5>1. Yearly limits by supplier</h5>
<p class="text-muted" style="max-width:950px">Tax is deducted only once the year's payments to a supplier cross the limit for the section. Limits used: @foreach($limits as $k=>$l){{ $k }} {{ number_format($l[1]) }}@if(!$loop->last), @endif @endforeach. Please confirm these against the current law. The amount is the year's bills before GST, less debit notes.</p>
<div class="fna-tablebox tdsx" style="max-width:1100px"><table class="table"><thead><tr><th>Supplier</th><th>PAN</th><th>Section</th><th class="n">Limit</th><th class="n">Billed</th><th class="n">TDS deducted</th><th>Result</th></tr></thead><tbody>
   @forelse($annual as $a)<tr><td>{{ $a['party'] }}</td><td>{{ $a['pan'] }}</td><td>{{ $a['section'] }}</td><td class="n">{{ $a['limit'] ? number_format($a['limit']) : '-' }}</td><td class="n">{{ $m($a['billed']) }}</td><td class="n">{{ $m($a['deducted']) }}</td><td @if($a['level']==='bad') style="color:#b00020;font-weight:700" @elseif($a['level']==='warn') style="color:#a05a00" @endif>{{ $a['status'] }}</td></tr>
   @empty<tr><td colspan="7" class="text-muted">No suppliers with TDS switched on have bills in this year.</td></tr>@endforelse
</tbody></table></div>
<h5 style="margin-top:18px">2. Deductions without a valid PAN</h5>
<p class="text-muted" style="max-width:950px">Where the supplier has no valid PAN the rate must be at least 20%. These deductions were made at a lower rate.</p>
<div class="fna-tablebox tdsx" style="max-width:1000px"><table class="table"><thead><tr><th>Supplier</th><th>Date</th><th class="n">Rate</th><th class="n">TDS</th></tr></thead><tbody>
   @forelse($nopan as $d)<tr><td>{{ $d['name'] }}</td><td>{{ date('d/m/Y', strtotime($d['date'])) }}</td><td class="n">{{ $d['rate'] ?? '?' }}%</td><td class="n">{{ $m($d['tds']) }}</td></tr>@empty<tr><td colspan="4" class="text-muted">None.</td></tr>@endforelse
</tbody></table></div>
<h5 style="margin-top:18px">3. Compare with Form 26AS / AIS</h5>
@if($cur)
<p class="text-muted" style="max-width:950px">Quarter: <strong>{{ $cur['label'] }}</strong> (change it on the Quarterly return tab). Save the department's list as CSV with a header row that has a PAN column and a tax-deducted column, then upload it. FNA shows every PAN where the two differ.</p>
<form method="post" action="{{ url('merchant/tds/reconcile') }}?q={{ $cur['key'] }}" enctype="multipart/form-data" class="d-flex gap-2 align-items-end" style="max-width:700px">@csrf<input type="file" name="file" class="form-control" accept=".csv,.txt" required><button class="btn btn-primary">Compare</button></form>
@if($recon)
<div class="fna-tablebox tdsx" style="max-width:1000px;margin-top:10px"><table class="table"><thead><tr><th>PAN</th><th>Supplier</th><th class="n">Books</th><th class="n">Department</th><th class="n">Difference</th></tr></thead><tbody>
   @foreach($recon as $r)<tr><td>{{ $r['pan'] }}</td><td>{{ $r['name'] }}</td><td class="n">{{ $m($r['books']) }}</td><td class="n">{{ $m($r['dept']) }}</td><td class="n" @if(abs($r['diff'])>0.5) style="color:#b00020;font-weight:700" @endif>{{ $m($r['diff']) }}</td></tr>@endforeach
</tbody></table></div>@endif
<h5 style="margin-top:18px">4. Certificates (Form 16A style)</h5>
<p><a class="btn btn-outline-primary" target="_blank" href="{{ url('merchant/tds/certificate?q='.$cur['key']) }}">Open certificates for {{ $cur['label'] }}</a> <span class="text-muted" style="font-size:12px">One page per supplier. Use the browser's Print, then Save as PDF.</span></p>
@else<p class="text-muted">No TDS has been deducted yet.</p>@endif

@elseif($tab==='deposits')
<p class="text-muted" style="max-width:950px">Each payment you made to the government (a debit to TDS Payable) is listed here. Enter the challan details from the receipt, and the month of deduction it pays for. Challan details go into the quarterly return. TDS is due on the 7th of the next month (30 April for March).</p>
<div class="fna-tablebox tdsx" style="max-width:1200px"><table class="table">
   <thead><tr><th>Paid on</th><th class="n">Amount</th><th>For month</th><th>BSR code</th><th>Challan serial</th><th class="n">Interest</th><th class="n">Fee</th><th></th></tr></thead><tbody>
   @forelse($deposits as $d)
   <tr>
      <td><form id="f{{ $d->id }}" method="post" action="{{ url('merchant/tds/challan') }}" style="margin:0">@csrf<input type="hidden" name="statement_id" value="{{ $d->id }}"></form>{{ date('d/m/Y', strtotime($d->st_date)) }}<div class="text-muted" style="font-size:12px">{{ $d->voucher_no }}</div>@if($d->late_days)<div style="font-size:12px;color:#a05a00">{{ $d->late_days }} day(s) after the due date ({{ date('d/m/Y', strtotime($d->due)) }}). Interest may apply</div>@endif</td>
      <td class="n">{{ $m($d->amount) }}</td>
      <td><input form="f{{ $d->id }}" type="month" name="for_month" class="form-control" value="{{ $d->suggested }}" required style="width:150px"></td>
      <td><input form="f{{ $d->id }}" name="bsr_code" class="form-control" value="{{ $d->bsr_code }}" placeholder="7 digits" maxlength="7" style="width:100px"></td>
      <td><input form="f{{ $d->id }}" name="challan_serial" class="form-control" value="{{ $d->challan_serial }}" placeholder="up to 5 digits" maxlength="5" style="width:110px"></td>
      <td><input form="f{{ $d->id }}" name="interest" class="form-control" value="{{ $d->interest ?: '' }}" style="width:90px"></td>
      <td><input form="f{{ $d->id }}" name="fee" class="form-control" value="{{ $d->fee ?: '' }}" style="width:90px"></td>
      <td><button form="f{{ $d->id }}" class="btn btn-sm btn-primary">{{ $d->for_month ? 'Update' : 'Save' }}</button></td></tr>
   @empty<tr><td colspan="8" class="text-muted">No TDS deposits in the books yet. Categorise the bank line that paid the challan to the TDS Payable account.</td></tr>@endforelse
</tbody></table></div>
<h5 style="margin-top:18px">What is still to pay</h5>
<div class="fna-tablebox tdsx" style="max-width:900px"><table class="table"><thead><tr><th>Month of deduction</th><th>Due date</th><th class="n">Deducted</th><th class="n">Deposited</th><th class="n">Still to pay</th></tr></thead><tbody>
   @forelse($months as $x)<tr><td>{{ $x['label'] }}</td><td>{{ date('d/m/Y', strtotime($x['due_date'])) }}</td><td class="n">{{ $m($x['deducted']) }}</td><td class="n">{{ $m($x['deposited']) }}</td><td class="n">{{ $m($x['outstanding']) }}</td></tr>@empty<tr><td colspan="5" class="text-muted">No TDS deducted yet.</td></tr>@endforelse
</tbody></table></div>

@else
@if(!$cur)
   <div class="alert alert-secondary" style="max-width:900px">No TDS has been deducted yet, so there is nothing to report.</div>
@else
<form method="get" style="margin:0 0 8px"><input type="hidden" name="tab" value="return"><label style="display:inline-flex;gap:6px;align-items:center">Quarter
   <select name="q" class="form-select" style="width:auto;font-weight:700;color:var(--fna-green)" onchange="this.form.submit()">@foreach($quarters as $x)<option value="{{ $x['key'] }}" @if($x['key']===$cur['key']) selected @endif>{{ $x['label'] }}</option>@endforeach</select></label></form>
<p class="text-muted" style="max-width:950px"><b>{{ $form }}</b> (TDS on payments to residents other than salary). Due by {{ date('d/m/Y', strtotime($due)) }}. These are working papers: download the two tables and enter or import them in the return preparation utility, then file from your TDS login. @if($cur['fy']>=2026)From 1 April 2026 the Income-tax Act, 2025 applies, so the return uses its section and payment codes, not the old 194 numbers. Please check the codes against the department's current list.@endif</p>
@if($cur['fy']>=2026)
<h5>Return file for the department</h5>
<div style="max-width:950px">
@if($file['issues'])<div class="alert alert-warning"><b>Not ready to download yet:</b><ul style="margin:6px 0 0 18px">@foreach($file['issues'] as $i)<li>{{ $i }}</li>@endforeach</ul></div>
@else<p><a class="btn btn-primary" href="{{ url('merchant/tds/return-file?q='.$cur['key']) }}">Download {{ $form }} return file ({{ $file['summary']['deductees'] }} deductees, {{ $file['summary']['challans'] }} challans)</a></p>@endif
@foreach($file['notes'] as $n)<div class="text-muted" style="font-size:12px">{{ $n }}</div>@endforeach
<p class="text-muted" style="font-size:12px">Built to the department's Form 140 file format (NS1). Nothing is filed: check the file with the department's File Validation Utility, import the challan .csi file there, then upload from your TDS login. If it reports errors, tell me the message.</p>
<details @if($file['issues'] && !empty($rd)===false) open @endif><summary><b>Return details</b> (person responsible, earlier filing)</summary>
<form method="post" action="{{ url('merchant/tds/return-details') }}" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px;margin-top:8px">@csrf
@php $f = fn($k,$d='') => old($k, $rd->$k ?? $d); @endphp
<label>Name<input class="form-control" name="resp_name" value="{{ $f('resp_name') }}" maxlength="75" required></label>
<label>Designation<input class="form-control" name="resp_designation" value="{{ $f('resp_designation','Director') }}" maxlength="20" required></label>
<label>PAN<input class="form-control" name="resp_pan" value="{{ $f('resp_pan') }}" maxlength="10" required></label>
<label>Address<input class="form-control" name="resp_address" value="{{ $f('resp_address') }}" maxlength="120" required></label>
<label>State<input class="form-control" name="resp_state" value="{{ $f('resp_state','Haryana') }}" required></label>
<label>Pincode<input class="form-control" name="resp_pin" value="{{ $f('resp_pin') }}" maxlength="6" required></label>
<label>Email<input class="form-control" name="resp_email" value="{{ $f('resp_email') }}" required></label>
<label>Phone (10 digits)<input class="form-control" name="resp_phone" value="{{ $f('resp_phone') }}" maxlength="10" required></label>
<label>Deductor type<select class="form-select" name="deductor_type">@foreach(['K'=>'K - Company','A'=>'A - State govt','C'=>'C - Central govt','P'=>'P - Individual/HUF','Q'=>'Q - AOP/BOI','L'=>'L - Local authority','N'=>'N - Firm','T'=>'T - Trust'] as $k=>$l)<option value="{{ $k }}" @if($f('deductor_type','K')===$k) selected @endif>{{ $l }}</option>@endforeach</select></label>
<label>Regular statement filed earlier?<select class="form-select" name="filed_earlier"><option value="N" @if($f('filed_earlier','N')==='N') selected @endif>No (first one)</option><option value="Y" @if($f('filed_earlier')==='Y') selected @endif>Yes</option></select></label>
<label>Previous token number<input class="form-control" name="prev_token" value="{{ $f('prev_token') }}" maxlength="15"></label>
<div style="align-self:end"><button class="btn btn-outline-primary">Save details</button></div>
</form></details></div>
@endif
<h5>1. Deducted and deposited, by month</h5>
<div class="fna-tablebox tdsx" style="max-width:900px"><table class="table"><thead><tr><th>Month</th><th>Deposit due</th><th class="n">Deducted</th><th class="n">Deposited (challans)</th><th class="n">Difference</th></tr></thead><tbody>
   @foreach($monthly as $x)<tr><td>{{ $x['label'] }}</td><td>{{ date('d/m/Y', strtotime($x['due'])) }}</td><td class="n">{{ $m($x['deducted']) }}</td><td class="n">{{ $m($x['deposited']) }}</td><td class="n" @if(abs($x['diff'])>0.5) style="color:#a05a00;font-weight:700" @endif>{{ $m($x['diff']) }}</td></tr>@endforeach
</tbody></table></div>
<p class="text-muted" style="max-width:950px">The difference must be nil before filing. A positive difference means tax deducted but not yet deposited with challan details (see the Deposits tab).</p>

<h5 style="margin-top:16px">2. Challan details <a class="btn btn-sm btn-outline-primary" style="margin-left:8px" href="{{ url('merchant/tds/challans.csv?q='.$cur['key']) }}">Download CSV</a></h5>
<div class="fna-tablebox tdsx" style="max-width:900px"><table class="table"><thead><tr><th>Month</th><th>Deposited on</th><th>BSR</th><th>Serial</th><th class="n">Tax</th><th class="n">Interest</th><th class="n">Fee</th></tr></thead><tbody>
   @forelse($challans as $c)<tr><td>{{ date('M Y', strtotime($c->for_month.'-01')) }}</td><td>{{ date('d/m/Y', strtotime($c->st_date)) }}</td><td>{{ $c->bsr_code ?: '(missing)' }}</td><td>{{ $c->challan_serial ?: '(missing)' }}</td><td class="n">{{ $m((float)$c->debit) }}</td><td class="n">{{ $m($c->interest) }}</td><td class="n">{{ $m($c->fee) }}</td></tr>@empty<tr><td colspan="7" class="text-muted">No challan details entered for this quarter.</td></tr>@endforelse
</tbody></table></div>

<h5 style="margin-top:16px">3. Deductees <a class="btn btn-sm btn-outline-primary" style="margin-left:8px" href="{{ url('merchant/tds/deductees.csv?q='.$cur['key']) }}">Download CSV</a></h5>
<div class="fna-tablebox tdsx" style="max-width:1200px"><table class="table"><thead><tr><th>Deductee</th><th>PAN</th><th>Section</th><th>Credited on</th><th class="n">Amount</th><th>Deducted on</th><th class="n">Rate</th><th class="n">TDS</th><th>Check</th></tr></thead><tbody>
   @forelse($ded as $d)<tr><td>{{ $d['name'] ?: '(unknown)' }}<div class="text-muted" style="font-size:12px">{{ $d['voucher_no'] }}</div></td><td>{{ $d['pan'] }}</td><td>{{ $d['section'] }}</td><td>{{ $d['credit_date'] ? date('d/m/Y', strtotime($d['credit_date'])) : '' }}</td><td class="n">{{ $d['base']!==null ? $m($d['base']) : '' }}</td><td>{{ date('d/m/Y', strtotime($d['date'])) }}</td><td class="n">{{ $d['rate'] }}</td><td class="n">{{ $m($d['tds']) }}</td>
      <td style="font-size:12px;color:#a05a00">@foreach($d['issues'] as $i)<div>{{ $i }}</div>@endforeach</td></tr>
   @empty<tr><td colspan="9" class="text-muted">No TDS deducted in this quarter.</td></tr>@endforelse
</tbody></table></div>
<p class="text-muted" style="max-width:950px">Amount is worked out as TDS divided by the deductee's rate, so check it when a different rate was applied. Reversed entries are left out.</p>
@endif
@endif
@endsection
