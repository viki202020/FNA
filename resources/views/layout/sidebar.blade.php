@php
   $fnaMenu = [
      ['Dashboard', '/merchant', ['merchant']],
      ['head', 'Accounts'],
      ['Vouchers', '/merchant/vouchers', ['merchant/vouchers*', 'merchant/voucher/*']],
      ['Ledgers', '/merchant/ledgers', ['merchant/ledgers*', 'merchant/ledger-by-head/*']],
      ['Bank statement', '/merchant/statement', ['merchant/statement*']],
      ['Cheque register', '/merchant/cheque-register', ['merchant/cheque-register*']],
      ['Bank reconciliation', '/merchant/bank-reconciliation', ['merchant/bank-reconciliation*']],
      ['head', 'Fin statements'],
      ['Trial balance', '/merchant/trial-balance', ['merchant/trial-balance*']],
      ['Balance sheet', '/merchant/balance-sheet', ['merchant/balance-sheet*']],
      ['Profit and loss', '/merchant/profit-loss', ['merchant/profit-loss*']],
      ['Schedule III', '/merchant/financial-statements', ['merchant/financial-statements*']],
      ['Budgets', '/merchant/budgets', ['merchant/budgets*']],
      ['Fixed assets', '/merchant/fixed-assets', ['merchant/fixed-assets*']],
      ['TDS return', '/merchant/tds', ['merchant/tds*']],
      ['Data analytics', '/merchant/data-analytics', ['merchant/data-analytics*']],
      ['head', 'Upload'],
      ['Bank txns file', '/merchant/upload-csv', ['merchant/upload-csv*']],
      ['Daily bank statements', '/merchant/bank-download', ['merchant/bank-download*']],
      ['Opening balances', '/merchant/opening-balance', ['merchant/opening-balance*']],
      ['Inventorise', '/merchant/inventorise', ['merchant/inventorise*']],
      ['GST reports', '/merchant/gst-reports', ['merchant/gst-reports*']],
      ['GSTR-2B', '/merchant/gstr2b', ['merchant/gstr2b*']],
      ['Journal txns file', '/merchant/upload-expencess-csv', ['merchant/upload-expencess-csv*']],
      ['Uncategorised entry', '/merchant/uncategorized-data', ['merchant/uncategorized-data*']],
      ['Receipts to match', '/merchant/receipts-to-match', ['merchant/receipts-to-match*']],
      ['Manage rules', '/merchant/manage-rules', ['merchant/manage-rules*']],
      ['Rule conflicts', '/merchant/rule-conflicts', ['merchant/rule-conflicts*']],
      ['Rule audit', '/merchant/rule-audit', ['merchant/rule-audit*']],
      ['head', 'Setup'],
      ['Company', '/merchant/entity', ['merchant/entity*']],
      ['Accounts', '/merchant/manage-account', ['merchant/manage-account*']],
      ['Departments', '/merchant/departments', ['merchant/departments*']],
      ['Account heads', '/merchant/account-head', ['merchant/account-head*']],
      ['Customers', '/merchant/customers', ['merchant/customers*']],
      ['Invoices', '/merchant/manage-invoice', ['merchant/manage-invoice*','merchant/invoices*']],
      ['Bills', '/merchant/manage-bill', ['merchant/manage-bill*','merchant/bills*']],
      ['Products', '/merchant/manage-product', ['merchant/manage-product*']],
      ['Posting accounts', '/merchant/posting-accounts', ['merchant/posting-accounts*']],
      ['Close book', '/merchant/manage-book', ['merchant/manage-book*'], 'admin'],
      ['Re-open a year', '/merchant/reopen-year', ['merchant/reopen-year*'], 'admin'],
      ['Users', '/merchant/users', ['merchant/users*'], 'admin'],
      ['Change password', '/merchant/change-password', ['merchant/change-password*']],
   ];
   $fnaAdmin = session('role', 'admin') === 'admin';
   foreach (['Company','Departments','Account heads','Posting accounts','Opening balances'] as $adminOnly) { foreach ($fnaMenu as $k => $it) { if ($it[0] === $adminOnly) { $fnaMenu[$k][3] = 'admin'; } } }
@endphp
<nav id="sidebarMenu" class="sidebar fna-sidebar d-lg-block collapse">
   <div class="fna-brand">FNA<small>Mobilpay</small></div>
   @php $fnaCos = \App\Support\Companies::listing(); $fnaCur = (int) session('merchant_id'); @endphp
   <div style="padding:6px 12px 8px">
      <form method="post" action="{{ URL('merchant/switch-company') }}" style="margin:0">@csrf
         <select name="company_id" class="form-select form-select-sm" onchange="this.form.submit()" title="Company" @if(count($fnaCos)<2) disabled @endif>
            @foreach($fnaCos as $cid=>$cname)<option value="{{ $cid }}" @if($cid===$fnaCur) selected @endif>{{ $cname }}</option>@endforeach
         </select>
      </form>
      @if($fnaAdmin && count($fnaCos) < \App\Support\Companies::MAX)
         <details style="margin-top:4px"><summary style="cursor:pointer;font-size:12px">+ Add a company</summary>
            <form method="post" action="{{ URL('merchant/add-company') }}" style="margin:4px 0 0">@csrf<input class="form-control form-control-sm mb-1" name="company_name" placeholder="Company name" required maxlength="120"><button class="btn btn-sm btn-primary">Add</button></form>
         </details>
      @endif
   </div>
   @foreach($fnaMenu as $item)
      @if(($item[3] ?? '')==='admin' && !$fnaAdmin) @continue @endif
      @if($item[0]=='head')
         <div class="fna-head">{{ $item[1] }}</div>
      @else
         <a href="{{ URL($item[1]) }}" class="fna-link @if(request()->is($item[2])) active @endif">{{ $item[0] }}</a>
      @endif
   @endforeach
   <div class="fna-foot">
      <form method="post" action="{{ URL('logout') }}" style="margin:0">@csrf<button type="submit" class="fna-link" style="background:none;border:0;width:100%;text-align:left;cursor:pointer">Sign out</button></form>
   </div>
</nav>
