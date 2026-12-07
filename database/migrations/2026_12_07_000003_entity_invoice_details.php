<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Details printed on invoices: PAN, a line under the title, bank details for payment, and a signature image. */
return new class extends Migration {
    public function up()
    {
        Schema::table('entity', function (Blueprint $t) {
            foreach (['pan' => 10, 'tagline' => 120, 'bank_name' => 120, 'bank_account' => 30, 'bank_ifsc' => 15, 'bank_branch' => 80, 'signature_file' => 80] as $c => $len) {
                if (!Schema::hasColumn('entity', $c)) { $t->string($c, $len)->nullable(); }
            }
        });
    }

    public function down() { /* nothing is dropped */ }
};
