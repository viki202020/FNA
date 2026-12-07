<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * Depreciation, worked out two ways side by side:
 *   Companies Act (Schedule II): straight line on cost less residual value over the useful life, from the date put to use, by days.
 *   Income Tax Act: written-down value by block of assets; an addition used for fewer than 180 days in the year gets half the rate.
 * The books take the Companies Act figure. The tax figure is for the tax computation. Years run 1 April to 31 March.
 */
class FixedAssets
{
    /** category => [label, useful life (years), residual %, income-tax block, block rate %]. Presets only: every value can be changed on the asset. */
    const PRESETS = [
        'building' => ['Building (RCC)', 60, 5, 'Buildings (other than residential)', 10],
        'furniture' => ['Furniture and fittings', 10, 5, 'Furniture and fittings', 10],
        'office' => ['Office equipment', 5, 5, 'Plant and machinery', 15],
        'computer' => ['Computers and laptops', 3, 5, 'Computers and software', 40],
        'server' => ['Servers and networks', 6, 5, 'Computers and software', 40],
        'vehicle' => ['Motor car', 8, 5, 'Motor cars', 15],
        'plant' => ['Plant and machinery (general)', 15, 5, 'Plant and machinery', 15],
        'electrical' => ['Electrical installations', 10, 5, 'Plant and machinery', 15],
        'software' => ['Software and other intangibles', 5, 0, 'Intangible assets', 25],
    ];

    public static function fyBounds($fyStart) { return [$fyStart . '-04-01', ($fyStart + 1) . '-03-31']; }

    public static function fyOf($date) { $m = (int) date('n', strtotime($date)); $y = (int) date('Y', strtotime($date)); return $m >= 4 ? $y : $y - 1; }

    private static function days($from, $to) { return max(0, (int) floor((strtotime($to) - strtotime($from)) / 86400) + 1); }

    /** Companies Act depreciation charged up to and including $upTo (in total, since the asset was put to use). */
    public static function caCumulative($a, $upTo)
    {
        $end = $a->disposed_date && $a->disposed_date < $upTo ? $a->disposed_date : $upTo;
        if ($end < $a->use_date) { return 0.0; }
        $base = (float) $a->cost * (1 - (float) $a->residual_pct / 100);
        $annual = (float) $a->life_years > 0 ? $base / (float) $a->life_years : 0;
        return round(min($base, $annual * self::days($a->use_date, $end) / 365), 2);
    }

    /** Companies Act: opening accumulated, charge for the year, closing accumulated and net block for one asset. */
    public static function ca($a, $fyStart)
    {
        [$from, $to] = self::fyBounds($fyStart);
        $open = self::caCumulative($a, date('Y-m-d', strtotime($from . ' -1 day')));
        $close = self::caCumulative($a, $to);
        return ['open_acc' => $open, 'charge' => round($close - $open, 2), 'close_acc' => $close, 'wdv' => round((float) $a->cost - $close, 2)];
    }

    public static function assets()
    {
        return DB::table('fixed_assets')->where('merchant_id', Session::get('merchant_id'))->orderBy('use_date')->orderBy('id')->get();
    }

    /** Companies Act table for the year: assets that were in use in it (not disposed before it began, put to use before it ended). */
    public static function caYear($assets, $fyStart)
    {
        [$from, $to] = self::fyBounds($fyStart);
        $rows = []; $tot = ['cost' => 0.0, 'open_acc' => 0.0, 'charge' => 0.0, 'close_acc' => 0.0, 'wdv' => 0.0];
        foreach ($assets as $a) {
            if ($a->use_date > $to || ($a->disposed_date && $a->disposed_date < $from)) { continue; }
            $r = self::ca($a, $fyStart) + ['asset' => $a];
            $rows[] = $r;
            $tot['cost'] += $a->cost; foreach (['open_acc', 'charge', 'close_acc', 'wdv'] as $k) { $tot[$k] += $r[$k]; }
        }
        return [$rows, array_map(fn($v) => round($v, 2), $tot)];
    }

    /**
     * Income-tax depreciation by block, year by year from the first year any asset was used, up to $fyStart.
     * Returns the rows for $fyStart: block, rate, opening WDV, additions (full and half-year), sales, depreciation, closing WDV.
     */
    public static function itYear($assets, $fyStart)
    {
        if ($assets->isEmpty()) { return []; }
        $first = min(array_map(fn($a) => self::fyOf($a->use_date), $assets->all()));
        $blocks = [];
        foreach ($assets as $a) { $blocks[$a->it_block . '|' . (float) $a->it_rate] = ['block' => $a->it_block, 'rate' => (float) $a->it_rate]; }
        $wdv = array_fill_keys(array_keys($blocks), 0.0); $out = [];
        for ($fy = $first; $fy <= $fyStart; $fy++) {
            [$from, $to] = self::fyBounds($fy);
            foreach ($blocks as $k => $b) {
                $full = 0.0; $half = 0.0; $sales = 0.0;
                foreach ($assets as $a) {
                    if ($a->it_block . '|' . (float) $a->it_rate !== $k) { continue; }
                    if ($a->use_date >= $from && $a->use_date <= $to) { if (self::days($a->use_date, $to) >= 180) { $full += $a->cost; } else { $half += $a->cost; } }
                    if ($a->disposed_date && $a->disposed_date >= $from && $a->disposed_date <= $to) { $sales += (float) $a->disposal_value; }
                }
                $open = $wdv[$k];
                $base = max(0.0, $open + $full - $sales);
                $dep = round($b['rate'] / 100 * $base + $b['rate'] / 200 * $half, 2);
                $close = round($open + $full + $half - $sales - $dep, 2);
                $gain = $open + $full + $half - $sales < 0 ? round($sales - $open - $full - $half, 2) : 0.0;   // sale proceeds above the whole block
                if ($close < 0) { $close = 0.0; }
                $wdv[$k] = $close;
                if ($fy === $fyStart) { $out[] = $b + ['open' => round($open, 2), 'full' => round($full, 2), 'half' => round($half, 2), 'sales' => round($sales, 2), 'dep' => $dep, 'close' => $close, 'gain' => $gain]; }
            }
        }
        return $out;
    }
}
