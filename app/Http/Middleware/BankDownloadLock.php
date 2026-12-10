<?php

namespace App\Http\Middleware;

use App\Support\BankDownloads;
use Closure;
use Illuminate\Http\Request;

/** At the third daily alert, everything except the download page, the statement upload and logout is closed until the statement is in. */
class BankDownloadLock
{
    public function handle(Request $request, Closure $next)
    {
        if (session()->has('merchant_id') && !$request->is('merchant/bank-download*', 'merchant/upload-csv*', 'merchant/file-import', 'logout*')
            && $request->isMethod('get') && !$request->ajax() && BankDownloads::locked()) {
            return redirect('merchant/bank-download')->withErrors(['The statement must be downloaded before you carry on.']);
        }
        return $next($request);
    }
}
