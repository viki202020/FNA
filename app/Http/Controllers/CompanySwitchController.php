<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Support\Companies;
use Session;

/** Switch between the companies of one login, and add a new one (at most three). */
class CompanySwitchController extends Controller
{
    public function switch(Request $request)
    {
        try { Companies::open((int) $request->input('company_id')); }
        catch (\Throwable $e) { return back()->withErrors([$e->getMessage()]); }
        return redirect('merchant')->with('success_msg', 'Now working on ' . Companies::name(Session::get('merchant_id')) . '.');
    }

    /** Creates an empty set of books for another company in the group, opens it, and goes to the Company screen to fill in its details. */
    public function add(Request $request)
    {
        abort_unless(Session::get('role', 'admin') === 'admin', 403);
        $request->validate(['company_name' => 'required|max:120']);
        if (count(Companies::ids()) >= Companies::MAX) { return back()->withErrors(['One login can work on at most ' . Companies::MAX . ' companies.']); }
        $id = DB::transaction(function () use ($request) {
            // the company's own record: it cannot be logged into (no real email, a random password nobody knows)
            $cid = DB::table('merchant')->insertGetId([
                'name' => $request->input('company_name'), 'email' => 'company-' . Str::random(12) . '@fna.invalid', 'mobile' => '0', 'password' => Hash::make(Str::random(40)),
                'status' => 1, 'created_by' => Session::get('id'), 'created_at' => now()->format('d-m-Y H:i:s'), 'updated_by' => Session::get('id'), 'updated_at' => now()->format('d-m-Y H:i:s'),
                'role' => 'admin', 'company_id' => null,
            ]);
            DB::table('login_companies')->insert(['login_id' => Session::get('id'), 'company_id' => $cid, 'created_at' => now(), 'updated_at' => now()]);
            return $cid;
        });
        Companies::open($id);
        return redirect('merchant/entity')->with('success_msg', 'Company added. Fill in its details to start.');
    }
}
