<?php

namespace App\Http\Controllers;

use App\Support\BankDownloads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Session;

/** The daily bank statement reminder: the page it leads to, the once-a-minute status check, and the admin settings. */
class BankDownloadController extends Controller
{
    public function status()
    {
        return response()->json(BankDownloads::status());
    }

    public function index()
    {
        $m = Session::get('merchant_id');
        $banks = BankDownloads::settings()->map(function ($b) {
            [$f, $t] = BankDownloads::range($b->head_id);
            $d = DB::table('bank_download_days')->where(['merchant_id' => $b->merchant_id, 'head_id' => $b->head_id, 'day' => BankDownloads::now()->toDateString()])->first();
            return ['id' => $b->head_id, 'name' => $b->label ?: $b->name, 'from' => $f->format('d/m/Y'), 'to' => $t->format('d/m/Y'), 'done' => $d && $d->done_at ? $d->done_how : null, 'stage' => $d->stage ?? 0];
        });
        $all = DB::table('head')->where('account_type_id', 3)->where('merchant', $m)->where('status', 1)->get(['id', 'name']);
        $on = DB::table('bank_download_settings')->where('merchant_id', $m)->pluck('enabled', 'head_id');
        $log = DB::table('bank_download_days as d')->join('head as h', 'h.id', '=', 'd.head_id')->where('d.merchant_id', $m)->orderByDesc('d.day')->orderByDesc('d.id')->limit(30)->get(['d.*', 'h.name']);
        return view('bank_download.index', ['banks' => $banks, 'all' => $all, 'on' => $on, 'log' => $log, 'isAdmin' => session('role', 'admin') === 'admin']);
    }

    public function settings(Request $request)
    {
        $m = Session::get('merchant_id');
        $request->validate(['banks' => 'array', 'banks.*' => 'integer']);
        $ids = DB::table('head')->where('account_type_id', 3)->where('merchant', $m)->pluck('id')->all();
        foreach ($ids as $id) {
            $enabled = in_array($id, (array) $request->input('banks', [])) ? 1 : 0;
            $ex = DB::table('bank_download_settings')->where(['merchant_id' => $m, 'head_id' => $id])->exists();
            if ($ex) { DB::table('bank_download_settings')->where(['merchant_id' => $m, 'head_id' => $id])->update(['enabled' => $enabled, 'updated_at' => now()]); }
            elseif ($enabled) { DB::table('bank_download_settings')->insert(['merchant_id' => $m, 'head_id' => $id, 'enabled' => 1, 'created_at' => now(), 'updated_at' => now()]); }
        }
        return back()->with('success_msg', 'Saved.');
    }

    public function clear(Request $request)
    {
        $request->validate(['head_id' => 'required|integer', 'how' => 'required|in:no_transactions,skipped', 'note' => 'required|max:200'], ['note.required' => 'Please say why.']);
        if (session('role', 'admin') !== 'admin') { abort(403); }
        $ok = DB::table('bank_download_settings')->where(['merchant_id' => Session::get('merchant_id'), 'head_id' => $request->input('head_id')])->exists();
        if (!$ok) { abort(404); }
        BankDownloads::finish($request->input('head_id'), $request->input('how'), $request->input('note'));
        return redirect('merchant/bank-download')->with('success_msg', 'Recorded.');
    }
}
