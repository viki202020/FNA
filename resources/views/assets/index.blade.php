@extends('layout.master')
@section('title', 'Fixed assets')
@section('sidebar')
   @parent
   @include('layout.sidebar')
@endsection
@section('contentbody')
@php $m = fn($v) => number_format((float) $v, 2); $tabs = ['register' => 'Asset register', 'dep' => 'Depreciation']; @endphp
<style>.fax td.n,.fax th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}</style>
<h1 class="mb-1">Fixed assets</h1>
<div class="fna-radios mb-2">@foreach($tabs as $k=>$tt)<label class="{{ $k===$tab ? 'on' : '' }}"><a href="?tab={{ $k }}&fy={{ $fy }}" style="color:inherit;text-decoration:none">{{ $tt }}</a></label>@endforeach</div>
@if(session('success_msg'))<div class="alert alert-success" style="max-width:1100px">{{ session('success_msg') }}</div>@endif
@if(session('error_msg'))<div class="alert alert-danger" style="max-width:1100px">{{ session('error_msg') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" style="max-width:1100px">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

@if($tab==='register')
<div class="fna-tablebox fax" style="max-width:1200px"><table class="table"><thead><tr><th>Asset</th><th>In use from</th><th class="n">Cost</th><th class="n">Life (years)</th><th>Tax block</th><th class="n">Tax rate</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($assets as $a)<tr><td>{{ $a->name }}<div class="text-muted" style="font-size:12px">{{ $presets[$a->category][0] ?? '' }}</div></td><td>{{ date('d/m/Y', strtotime($a->use_date)) }}</td><td class="n">{{ $m($a->cost) }}</td><td class="n">{{ $a->life_years+0 }}</td><td>{{ $a->it_block }}</td><td class="n">{{ $a->it_rate+0 }}%</td>
   <td>@if($a->disposed_date)Disposed {{ date('d/m/Y', strtotime($a->disposed_date)) }} for {{ $m($a->disposal_value) }}@else In use @endif</td>
   <td>@if(!$a->disposed_date)<a href="#" class="fw-bold disp" data-id="{{ $a->id }}" data-name="{{ $a->name }}">Sold or written off</a>@endif</td></tr>
@empty<tr><td colspan="8" class="text-muted">No assets yet. Add one below.</td></tr>@endforelse
</tbody></table></div>
<div class="fna-section-title" style="margin-top:14px">Add an asset</div>
<form method="post" action="{{ url('merchant/fixed-assets') }}" style="max-width:1100px" class="row" data-kb>@csrf
   <div class="col-md-4 mb-2"><label>NAME</label><input class="form-control" name="name" required maxlength="150" placeholder="e.g. Dell laptop, serial 123"></div>
   <div class="col-md-3 mb-2"><label>KIND OF ASSET</label><select class="form-select" name="category" id="acat"><option value="">Choose to fill the rest</option>@foreach($presets as $k=>$p)<option value="{{ $k }}">{{ $p[0] }}</option>@endforeach</select></div>
   <div class="col-md-2 mb-2"><label>BOUGHT ON</label><input type="date" class="form-control" name="purchase_date"></div>
   <div class="col-md-3 mb-2"><label>PUT TO USE ON *</label><input type="date" class="form-control" name="use_date" required></div>
   <div class="col-md-2 mb-2"><label>COST (BEFORE GST CREDIT) *</label><input class="form-control" name="cost" required></div>
   <div class="col-md-2 mb-2"><label>USEFUL LIFE (YEARS) *</label><input class="form-control" name="life_years" id="alife" required></div>
   <div class="col-md-2 mb-2"><label>RESIDUAL VALUE %</label><input class="form-control" name="residual_pct" id="ares" value="5" required></div>
   <div class="col-md-3 mb-2"><label>INCOME TAX BLOCK *</label><input class="form-control" name="it_block" id="ablock" required></div>
   <div class="col-md-2 mb-2"><label>TAX RATE % *</label><input class="form-control" name="it_rate" id="arate" required></div>
   <div class="col-md-8 mb-2"><label>NOTES</label><input class="form-control" name="notes" maxlength="300"></div>
   <div class="col-12 mt-1"><button class="btn btn-primary">Add asset</button> <span class="text-muted" style="font-size:12px">Life and tax rate fill in from the kind of asset (Schedule II lives, Income Tax block rates); change them if yours differ.</span></div>
</form>
<div id="dispscrim" style="position:fixed;inset:0;background:rgba(1,54,2,.35);display:none;align-items:flex-start;justify-content:center;padding:60px 16px;z-index:2000">
   <div style="background:#fff;border-radius:12px;width:100%;max-width:460px;padding:16px 18px">
      <h1 style="font-size:18px;margin:0 0 6px" id="dispname">Asset</h1>
      <p class="text-muted">Depreciation stops on the date. Book the sale itself with a journal: the gain or loss is the sale value less the net book value on that date (shown on the Depreciation tab).</p>
      <form method="post" id="dispform">@csrf<label>DATE</label><input type="date" class="form-control mb-2" name="disposed_date" required><label>SALE VALUE (0 IF WRITTEN OFF)</label><input class="form-control mb-2" name="disposal_value" value="0" required>
      <button class="btn btn-primary">Save</button> <a href="#" class="btn btn-outline-primary" id="dispx">Cancel</a></form>
   </div>
</div>

@else
<form method="get" style="margin:0 0 8px"><input type="hidden" name="tab" value="dep"><label style="display:inline-flex;gap:6px;align-items:center">Financial year <select name="fy" class="form-select" style="width:auto" onchange="this.form.submit()">@foreach($years as $y)<option value="{{ $y }}" @if($y==$fy) selected @endif>{{ $y }}-{{ substr($y+1,2) }}</option>@endforeach</select></label></form>
<h5>1. Companies Act: straight line, for the books</h5>
<p class="text-muted" style="max-width:950px">Cost less residual value, over the useful life, from the date the asset was put to use, by days. This is the figure that goes into the books.</p>
<div class="fna-tablebox fax" style="max-width:1200px"><table class="table"><thead><tr><th>Asset</th><th class="n">Cost</th><th class="n">Accumulated at start</th><th class="n">Charge for the year</th><th class="n">Accumulated at end</th><th class="n">Net book value</th></tr></thead><tbody>
@forelse($ca as $r)<tr><td>{{ $r['asset']->name }}@if($r['asset']->disposed_date)<div class="text-muted" style="font-size:12px">Disposed {{ date('d/m/Y', strtotime($r['asset']->disposed_date)) }} for {{ $m($r['asset']->disposal_value) }}; book value then {{ $m($r['asset']->cost - $r['close_acc']) }}, so {{ ($r['asset']->disposal_value - ($r['asset']->cost - $r['close_acc'])) >= 0 ? 'gain' : 'loss' }} {{ $m(abs($r['asset']->disposal_value - ($r['asset']->cost - $r['close_acc']))) }}</div>@endif</td><td class="n">{{ $m($r['asset']->cost) }}</td><td class="n">{{ $m($r['open_acc']) }}</td><td class="n">{{ $m($r['charge']) }}</td><td class="n">{{ $m($r['close_acc']) }}</td><td class="n">{{ $m($r['wdv']) }}</td></tr>
@empty<tr><td colspan="6" class="text-muted">No assets in use in this year.</td></tr>@endforelse
@if(count($ca))<tr style="font-weight:700"><td>Total</td><td class="n">{{ $m($caTot['cost']) }}</td><td class="n">{{ $m($caTot['open_acc']) }}</td><td class="n">{{ $m($caTot['charge']) }}</td><td class="n">{{ $m($caTot['close_acc']) }}</td><td class="n">{{ $m($caTot['wdv']) }}</td></tr>@endif
</tbody></table></div>
@if($run)
   <p class="mt-2"><span class="fna-chip paid">Booked</span> {{ $m($run->amount) }} as voucher <a class="fw-bold" href="{{ url('merchant/voucher/'.$run->voucher_no) }}">{{ $run->voucher_no }}</a>.</p>
@elseif($caTot['charge'] > 0)
   <form method="post" action="{{ url('merchant/fixed-assets/post') }}" class="d-flex flex-wrap gap-2 align-items-end mt-2" style="max-width:1000px">@csrf<input type="hidden" name="fy" value="{{ $fy }}">
      <div><label>DEBIT (DEPRECIATION EXPENSE)</label><select class="form-select" name="expense_head" required><option value="">Select</option>@foreach($heads as $h)<option value="{{ $h->id }}" @if($h->id==$expenseGuess) selected @endif>{{ $h->name }}</option>@endforeach</select></div>
      <div><label>CREDIT (ACCUMULATED DEPRECIATION)</label><select class="form-select" name="accum_head" required><option value="">Select</option>@foreach($heads as $h)<option value="{{ $h->id }}" @if($h->id==$accumGuess) selected @endif>{{ $h->name }}</option>@endforeach</select></div>
      <button class="btn btn-primary">Book {{ $m($caTot['charge']) }} to the books</button>
   </form>
   <p class="text-muted" style="font-size:12px;max-width:900px">One voucher dated 31 March. It can be done once for a year; to redo it, reverse the voucher first.</p>
@endif
<h5 style="margin-top:20px">2. Income Tax Act: written-down value by block, for the tax computation</h5>
<p class="text-muted" style="max-width:950px">Rate on the block's written-down value. Additions used for fewer than 180 days in the year get half the rate. Sale proceeds are taken off the block. Not booked in the accounts.</p>
<div class="fna-tablebox fax" style="max-width:1200px"><table class="table"><thead><tr><th>Block</th><th class="n">Rate</th><th class="n">Opening WDV</th><th class="n">Additions (180 days or more)</th><th class="n">Additions (under 180 days)</th><th class="n">Sales</th><th class="n">Depreciation</th><th class="n">Closing WDV</th></tr></thead><tbody>
@forelse($it as $r)<tr><td>{{ $r['block'] }}@if($r['gain']>0)<div style="font-size:12px;color:#a05a00">Sales exceed the block: {{ $m($r['gain']) }} is a short-term capital gain.</div>@endif</td><td class="n">{{ $r['rate']+0 }}%</td><td class="n">{{ $m($r['open']) }}</td><td class="n">{{ $m($r['full']) }}</td><td class="n">{{ $m($r['half']) }}</td><td class="n">{{ $m($r['sales']) }}</td><td class="n">{{ $m($r['dep']) }}</td><td class="n">{{ $m($r['close']) }}</td></tr>
@empty<tr><td colspan="8" class="text-muted">No assets.</td></tr>@endforelse
@if(count($it))<tr style="font-weight:700"><td>Total</td><td></td><td class="n">{{ $m(array_sum(array_column($it,'open'))) }}</td><td class="n">{{ $m(array_sum(array_column($it,'full'))) }}</td><td class="n">{{ $m(array_sum(array_column($it,'half'))) }}</td><td class="n">{{ $m(array_sum(array_column($it,'sales'))) }}</td><td class="n">{{ $m(array_sum(array_column($it,'dep'))) }}</td><td class="n">{{ $m(array_sum(array_column($it,'close'))) }}</td></tr>@endif
</tbody></table></div>
@php $diff = array_sum(array_column($it,'dep')) - $caTot['charge']; @endphp
@if(count($ca) || count($it))<p class="text-muted" style="max-width:950px">Tax depreciation less book depreciation for the year: <b>{{ $m($diff) }}</b>. A difference is a timing difference for deferred tax.</p>@endif
@endif
<div class="fna-foot-note">Rates and lives are the usual ones and can be changed on each asset. Please confirm them with the current Schedule II and Income Tax rules.</div>
@endsection
@push('script-js')
<script>
$(function(){
   var P=@json($presets);
   $('#acat').on('change',function(){var p=P[this.value];if(!p)return;$('#alife').val(p[1]);$('#ares').val(p[2]);$('#ablock').val(p[3]);$('#arate').val(p[4]);});
   $('.disp').on('click',function(e){e.preventDefault();$('#dispname').text($(this).data('name'));$('#dispform').attr('action','{{ url('merchant/fixed-assets') }}/'+$(this).data('id')+'/dispose');$('#dispscrim').css('display','flex');});
   $('#dispx').on('click',function(e){e.preventDefault();$('#dispscrim').hide();});
});
</script>
@endpush
