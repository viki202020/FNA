<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Credit notes (kind = credit, against a sales invoice) and debit notes (kind = debit, against a purchase bill) point at the original document. */
return new class extends Migration {
    public function up()
    {
        if (!Schema::hasColumn('billing_docs', 'against_id')) {
            Schema::table('billing_docs', function (Blueprint $t) { $t->unsignedBigInteger('against_id')->nullable()->index(); });
        }
    }

    public function down() { /* history is kept: nothing is dropped */ }
};
