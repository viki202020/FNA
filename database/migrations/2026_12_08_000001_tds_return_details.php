<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Details the department's TDS return file asks for that are not in the company record: the person responsible, deductor type, and the file sequence. */
return new class extends Migration {
    public function up()
    {
        if (!Schema::hasTable('tds_return_details')) {
            Schema::create('tds_return_details', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('merchant_id')->unique();
                $t->string('resp_name', 75)->nullable();
                $t->string('resp_designation', 20)->nullable();
                $t->string('resp_pan', 10)->nullable();
                $t->string('resp_address', 120)->nullable();
                $t->string('resp_state', 40)->nullable();
                $t->string('resp_pin', 6)->nullable();
                $t->string('resp_email', 75)->nullable();
                $t->string('resp_phone', 15)->nullable();
                $t->string('deductor_type', 1)->default('K');     // K = company
                $t->string('filed_earlier', 1)->default('N');     // a regular Form 140 statement already filed for an earlier period
                $t->string('prev_token', 15)->nullable();
                $t->unsignedInteger('file_seq')->default(0);
                $t->timestamps();
            });
        }
    }

    public function down() { /* nothing is dropped */ }
};
