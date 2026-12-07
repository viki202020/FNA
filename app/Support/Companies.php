<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/** The companies (sets of books) the signed-in login can switch between: its own, plus up to two more. Maximum three. */
class Companies
{
    const MAX = 3;

    public static function ownId()
    {
        $me = DB::table('merchant')->where('id', Session::get('id'))->first();
        return $me ? (int) ($me->company_id ?: $me->id) : 0;
    }

    /** Ids of every company this login may open, own first. */
    public static function ids()
    {
        $own = self::ownId();
        if (!$own) { return []; }
        $extra = DB::table('login_companies')->where('login_id', Session::get('id'))->orderBy('id')->pluck('company_id')->map(fn($v) => (int) $v)->all();
        return array_values(array_unique(array_merge([$own], $extra)));
    }

    public static function name($companyId)
    {
        $e = DB::table('entity')->where('merchant_id', $companyId)->orderBy('id')->value('name');
        return $e ?: (DB::table('merchant')->where('id', $companyId)->value('name') ?: 'Company ' . $companyId);
    }

    /** [id => name] for the switcher. */
    public static function listing()
    {
        $out = [];
        foreach (self::ids() as $id) { $out[$id] = self::name($id); }
        return $out;
    }

    public static function canOpen($companyId) { return in_array((int) $companyId, self::ids(), true); }

    /** Points the session at another of the login's companies. */
    public static function open($companyId)
    {
        if (!self::canOpen($companyId)) { throw new \RuntimeException('That company is not available to this login.'); }
        $own = self::ownId();
        $me = DB::table('merchant')->where('id', Session::get('id'))->first();
        Session::put('merchant_id', (int) $companyId);
        Session::put('role', (int) $companyId === $own ? ($me->role ?: 'admin') : 'admin');
        \App\Support\OpenDocuments::forget();
    }
}
