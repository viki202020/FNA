<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\FinancialYears;
use App\Support\FixedAssets;
use App\Support\VoucherNumber;
use Session;

/** Fixed asset register and yearly depreciation (Companies Act in the books, Income Tax by block for the tax computation). */
class FixedAssetController extends Controller
{
    private function merchant() { return Session::get('merchant_id'); }

    public function index(Request $request)
    {
        $assets = FixedAssets::assets();
        $now = FixedAssets::fyOf(date('Y-m-d'));
        $fy = (int) $request->input('fy', $now);
        $tab = $request->input('tab') === 'dep' ? 'dep' : 'register';
        $years = []; if ($assets->count()) { for ($y = $now; $y >= min(FixedAssets::fyOf($assets->first()->use_date), $now); $y--) { $years[] = $y; } } else { $years = [$now]; }
        [$ca, $caTot] = FixedAssets::caYear($assets, $fy);
        $run = DB::table('fixed_asset_runs as r')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->where('r.merchant_id', $this->merchant())->where('r.fy_start', $fy)->where('v.status', '!=', 'reversed')
            ->first(['r.*', 'v.voucher_no']);
        $heads = DB::table('head')->where('status', 1)->orderBy('name')->get(['id', 'name']);
        $guess = $heads->first(fn($h) => stripos($h->name, 'depreciation') !== false && stripos($h->name, 'accumulated') === false);
        return view('assets.index', ['assets' => $assets, 'fy' => $fy, 'tab' => $tab, 'years' => $years, 'ca' => $ca, 'caTot' => $caTot, 'it' => FixedAssets::itYear($assets, $fy), 'run' => $run,
            'heads' => $heads, 'expenseGuess' => $guess ? $guess->id : null, 'accumGuess' => ($heads->first(fn($h) => stripos($h->name, 'accumulated depreciation') !== false)->id ?? null), 'presets' => FixedAssets::PRESETS]);
    }

    public function store(Request $request)
    {
        $request->validate(['name' => 'required|max:150', 'use_date' => 'required|date', 'cost' => 'required|numeric|gt:0', 'life_years' => 'required|numeric|gt:0|max:100', 'residual_pct' => 'required|numeric|min:0|max:100',
            'it_block' => 'required|max:60', 'it_rate' => 'required|numeric|min:0|max:100', 'purchase_date' => 'nullable|date', 'notes' => 'nullable|max:300']);
        DB::table('fixed_assets')->insert([
            'merchant_id' => $this->merchant(), 'name' => $request->input('name'), 'category' => $request->input('category'), 'purchase_date' => $request->input('purchase_date') ?: null,
            'use_date' => $request->input('use_date'), 'cost' => $request->input('cost'), 'residual_pct' => $request->input('residual_pct'), 'life_years' => $request->input('life_years'),
            'it_block' => $request->input('it_block'), 'it_rate' => $request->input('it_rate'), 'notes' => $request->input('notes'), 'created_by' => Session::get('id'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return redirect('merchant/fixed-assets')->with('success_msg', 'Asset added.');
    }

    /** Records a sale or write-off. Depreciation stops on that date. The sale itself is booked with a journal. */
    public function dispose(Request $request, $id)
    {
        $request->validate(['disposed_date' => 'required|date', 'disposal_value' => 'required|numeric|min:0']);
        $a = DB::table('fixed_assets')->where('merchant_id', $this->merchant())->where('id', $id)->first();
        abort_unless($a, 404);
        if ($a->disposed_date) { return back()->withErrors(['That asset is already marked as disposed.']); }
        if ($request->input('disposed_date') < $a->use_date) { return back()->withErrors(['The disposal date is before the asset was put to use.']); }
        DB::table('fixed_assets')->where('id', $id)->update(['disposed_date' => $request->input('disposed_date'), 'disposal_value' => $request->input('disposal_value'), 'updated_at' => now()]);
        return redirect('merchant/fixed-assets')->with('success_msg', 'Disposal recorded.');
    }

    /** Books the year's Companies Act depreciation: debit the expense account, credit Accumulated Depreciation, dated the last day of the year. Once per year. */
    public function post(Request $request)
    {
        $request->validate(['fy' => 'required|integer', 'expense_head' => 'required|integer', 'accum_head' => 'required|integer']);
        $fy = (int) $request->input('fy');
        $back = 'merchant/fixed-assets?tab=dep&fy=' . $fy;
        $exists = DB::table('fixed_asset_runs as r')->join('vouchers as v', 'v.id', '=', 'r.voucher_id')->where('r.merchant_id', $this->merchant())->where('r.fy_start', $fy)->where('v.status', '!=', 'reversed')->exists();
        if ($exists) { return redirect($back)->with('error_msg', 'Depreciation for this year is already booked. Reverse that voucher first to book it again.'); }
        [, $tot] = FixedAssets::caYear(FixedAssets::assets(), $fy);
        $amount = round($tot['charge'], 2);
        if ($amount <= 0) { return redirect($back)->with('error_msg', 'There is no depreciation to book for this year.'); }
        [, $to] = FixedAssets::fyBounds($fy);
        if (!FinancialYears::acceptsDate($to)) { return redirect($back)->with('error_msg', 'That year is not open for entries. Re-open it first if it is closed.'); }
        $fyear = FinancialYears::yearForDate($to);
        try {
            DB::transaction(function () use ($request, $fy, $amount, $to, $fyear) {
                $no = VoucherNumber::sequence('DPV', 4)->next();
                $vid = DB::table('vouchers')->insertGetId(['merchant_id' => $this->merchant(), 'voucher_no' => $no, 'series' => 'DPV', 'fyear' => $fyear, 'voucher_date' => $to, 'status' => 'posted', 'version' => 1,
                    'narration' => 'Depreciation for ' . $fy . '-' . substr($fy + 1, 2) . ' (Companies Act, straight line)', 'created_by' => Session::get('id'), 'created_at' => now(), 'updated_at' => now()]);
                foreach ([[$request->input('expense_head'), $amount, '-'], [$request->input('accum_head'), '-', $amount]] as [$head, $dr, $cr]) {
                    DB::table('statement')->insert(['voucher_no' => $no, 'voucher_id' => $vid, 'debit' => $dr === '-' ? '-' : number_format($dr, 2, '.', ''), 'credit' => $cr === '-' ? '-' : number_format($cr, 2, '.', ''),
                        'remark' => 'Depreciation ' . $fy . '-' . substr($fy + 1, 2), 'head_id' => $head, 'st_date' => $to, 'fyear' => $fyear, 'status' => 1, 'opening' => 0, 'merchant_id' => $this->merchant(),
                        'created_at' => date('Y-m-d H:i:s'), 'created_by' => Session::get('id') ?: 0]);
                }
                DB::table('voucher_versions')->insert(['voucher_id' => $vid, 'version' => 1, 'action' => 'created', 'changed_by' => Session::get('id'), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('fixed_asset_runs')->insert(['merchant_id' => $this->merchant(), 'fy_start' => $fy, 'voucher_id' => $vid, 'amount' => $amount, 'created_by' => Session::get('id'), 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (\Throwable $e) { return redirect($back)->with('error_msg', 'Not booked: ' . $e->getMessage()); }
        return redirect($back)->with('success_msg', 'Depreciation of ' . number_format($amount, 2) . ' booked.');
    }
}
