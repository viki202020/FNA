<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * Daily bank statement download reminders. From 10:00 (India time) each day except Sunday, every bank account switched on here must have its statement
 * imported. Alerts come on the 15-minute marks: 3 alerts in all, the third locks navigation until the statement is in (or an admin records
 * "no transactions" or a skip). A person who arrives late starts at the next 15-minute mark, and still gets three.
 */
class BankDownloads
{
    const TZ = 'Asia/Kolkata';
    const START = '10:00';
    const MAX = 3;

    public static function now() { return Carbon::now(self::TZ); }

    public static function slot(Carbon $t) { return $t->copy()->setTime($t->hour, intdiv($t->minute, 15) * 15, 0); }

    public static function settings()
    {
        return DB::table('bank_download_settings as b')->join('head as h', 'h.id', '=', 'b.head_id')->where('b.merchant_id', Session::get('merchant_id'))->where('b.enabled', 1)
            ->get(['b.*', 'h.name']);
    }

    /** The statement dates still to be fetched: the day after the last bank line up to yesterday. */
    public static function range($headId)
    {
        $m = Session::get('merchant_id');
        $last = DB::table('statement')->where('merchant_id', $m)->where('head_id', $headId)->where('status', 1)->max('st_date');
        $from = $last ? Carbon::parse($last, self::TZ)->addDay() : self::now()->subDay();
        $to = self::now()->subDay()->startOfDay();
        if ($from->gt($to)) { $from = $to->copy(); }
        return [$from, $to];
    }

    /** Works out, for this moment, the alert to show (or null) and whether navigation is locked. Call once a minute from the open page. */
    public static function status($now = null)
    {
        $now = $now ?: self::now(); $m = Session::get('merchant_id');
        $out = ['alert' => null, 'locked' => false, 'banks' => []];
        if ($now->isSunday() || $now->format('H:i') < '09:00') { return $out; }
        $day = $now->toDateString();
        foreach (self::settings() as $b) {
            $row = DB::table('bank_download_days')->where(['merchant_id' => $m, 'head_id' => $b->head_id, 'day' => $day])->first();
            if ($row && $row->done_at) { continue; }
            if (!$row) {
                DB::table('bank_download_days')->insert(['merchant_id' => $m, 'head_id' => $b->head_id, 'day' => $day, 'first_seen_at' => $now->toDateTimeString(), 'created_at' => now(), 'updated_at' => now()]);
                $row = DB::table('bank_download_days')->where(['merchant_id' => $m, 'head_id' => $b->head_id, 'day' => $day])->first();
            }
            $first = Carbon::parse($row->first_seen_at, self::TZ);
            $startAt = Carbon::parse($day . ' ' . self::START, self::TZ);
            $firstMark = self::slot($first->copy()->subSeconds(90)); if ($firstMark->lt($first->copy()->subSeconds(90))) { $firstMark->addMinutes(15); }
            if ($firstMark->lt($startAt)) { $firstMark = $startAt; }
            $mark = self::slot($now); $stage = (int) $row->stage;
            if ($mark->gte($firstMark) && $stage < self::MAX && (!$row->last_slot || $mark->gt(Carbon::parse($row->last_slot, self::TZ)))) {
                $stage++;
                DB::table('bank_download_days')->where('id', $row->id)->update(['stage' => $stage, 'last_slot' => $mark->toDateTimeString(), 'updated_at' => now()]);
            }
            if ($stage === 0) { continue; }
            [$from, $to] = self::range($b->head_id);
            $row = DB::table('bank_download_days')->where('id', $row->id)->first();
            $item = ['head_id' => $b->head_id, 'bank' => $b->label ?: $b->name, 'from' => $from->format('d/m/Y'), 'to' => $to->format('d/m/Y'), 'stage' => $stage, 'mandatory' => $stage >= self::MAX,
                'slot' => $row->last_slot ?: $mark->toDateTimeString()];
            $out['banks'][] = $item;
            if ($stage >= self::MAX) { $out['locked'] = true; }
        }
        if ($out['banks']) { $out['alert'] = $out['banks'][0]; }
        return $out;
    }

    public static function locked() { return self::status()['locked']; }

    /** Mark a bank done for today: imported, no transactions, or skipped (holiday, bank down). Nothing is deleted; the day's row keeps who and why. */
    public static function finish($headId, $how, $note = null)
    {
        $m = Session::get('merchant_id'); $day = self::now()->toDateString();
        $key = ['merchant_id' => $m, 'head_id' => $headId, 'day' => $day];
        $data = ['done_at' => self::now()->toDateTimeString(), 'done_how' => $how, 'done_by' => Session::get('id'), 'note' => $note ? substr($note, 0, 200) : null, 'updated_at' => now()];
        if (DB::table('bank_download_days')->where($key)->exists()) { DB::table('bank_download_days')->where($key)->update($data); }
        else { DB::table('bank_download_days')->insert($key + $data + ['created_at' => now()]); }
    }
}
