<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marks a party whose TDS position (applicable or not, section, rate) has been confirmed, so FNA stops asking. */
return new class extends Migration {
    public function up()
    {
        if (!Schema::hasColumn('customer', 'tds_asked')) {
            Schema::table('customer', function (Blueprint $t) { $t->tinyInteger('tds_asked')->default(0); });
            // a party that already has TDS switched on with a rate has been decided
            \Illuminate\Support\Facades\DB::table('customer')->where('tds_status', 1)->whereNotNull('tds_rate')->where('tds_rate', '!=', '')->update(['tds_asked' => 1]);
        }
    }

    public function down() { /* nothing is dropped */ }
};
