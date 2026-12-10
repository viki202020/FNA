@extends('layout.master')
@section('content')
<h4>Daily bank statements</h4>
@if($errors->any())<div class="alert alert-warning" style="max-width:900px">{{ $errors->first() }}</div>@endif
@if(session('success_msg'))<div class="alert alert-success" style="max-width:900px">{{ session('success_msg') }}</div>@endif
<p class="text-muted" style="max-width:900px">From 10:00 each day (not Sundays) FNA reminds you to download each switched-on bank's statement and upload it. Download it from the bank's own site, then upload it on the Bank txns file page. Alerts come at 10:00, 10:15 and 10:30; the third locks the rest of FNA until the statement is in.</p>
<div class="fna-tablebox" style="max-width:900px"><table class="table"><thead><tr><th>Bank</th><th>Statement needed</th><th>Today</th><th></th></tr></thead><tbody>
@forelse($banks as $b)<tr><td>{{ $b['name'] }}</td><td>{{ $b['from'] }} to {{ $b['to'] }}</td>
<td>@if($b['done']) Done ({{ ['imported'=>'uploaded','no_transactions'=>'no transactions','skipped'=>'skipped'][$b['done']] ?? $b['done'] }}) @else Waiting @endif</td>
<td>@if(!$b['done'])<a class="btn btn-primary btn-sm" href="{{ url('merchant/upload-csv?bank='.$b['id']) }}">Upload statement</a>
@if($isAdmin)<form method="post" action="{{ url('merchant/bank-download/clear') }}" style="display:inline-flex;gap:4px;margin-left:6px">@csrf<input type="hidden" name="head_id" value="{{ $b['id'] }}">
<select name="how" class="form-select form-select-sm" style="width:auto"><option value="no_transactions">No transactions</option><option value="skipped">Skip today</option></select><input name="note" class="form-control form-control-sm" placeholder="Why (required)" required maxlength="200" style="width:170px"><button class="btn btn-outline-secondary btn-sm">Record</button></form>@endif @endif</td></tr>
@empty<tr><td colspan="4" class="text-muted">No bank is switched on for daily reminders.</td></tr>@endforelse
</tbody></table></div>
@if($isAdmin)
<h5 style="margin-top:18px">Which banks</h5>
<form method="post" action="{{ url('merchant/bank-download/settings') }}">@csrf
@foreach($all as $h)<label style="display:block"><input type="checkbox" name="banks[]" value="{{ $h->id }}" @if(!empty($on[$h->id])) checked @endif> {{ $h->name }}</label>@endforeach
<button class="btn btn-outline-primary btn-sm" style="margin-top:6px">Save</button></form>
@endif
<h5 style="margin-top:18px">Last 30 days</h5>
<div class="fna-tablebox" style="max-width:900px"><table class="table"><thead><tr><th>Date</th><th>Bank</th><th>Alerts</th><th>Result</th><th>Note</th></tr></thead><tbody>
@foreach($log as $l)<tr><td>{{ date('d/m/Y', strtotime($l->day)) }}</td><td>{{ $l->name }}</td><td>{{ $l->stage }}</td><td>{{ $l->done_at ? ($l->done_how) : 'not done' }}</td><td>{{ $l->note }}</td></tr>@endforeach
</tbody></table></div>
@endsection
