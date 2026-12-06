<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The company's TAN (tax deduction account number), used on TDS certificates and returns. */
return new class extends Migration {
    public function up()
    {
        if (!Schema::hasColumn('entity', 'tan')) {
            Schema::table('entity', function (Blueprint $t) { $t->string('tan', 10)->nullable(); });
        }
    }

    public function down() { /* nothing is dropped */ }
};
