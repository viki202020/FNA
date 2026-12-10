<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which bank accounts need a daily statement download, and what happened each day (alerts shown, when it was done or skipped). */
return new class extends Migration {
    public function up()
    {
        if (!Schema::hasTable('bank_download_settings')) {
            Schema::create('bank_download_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('merchant_id');
                $t->unsignedBigInteger('head_id');
                $t->string('label', 60)->nullable();
                $t->boolean('enabled')->default(true);
                $t->timestamps();
                $t->unique(['merchant_id', 'head_id']);
            });
        }
        if (!Schema::hasTable('bank_download_days')) {
            Schema::create('bank_download_days', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('merchant_id');
                $t->unsignedBigInteger('head_id');
                $t->date('day');
                $t->unsignedTinyInteger('stage')->default(0);          // alerts shown so far, 3 = navigation locked
                $t->dateTime('first_seen_at')->nullable();
                $t->dateTime('last_slot')->nullable();                  // the 15-minute mark of the latest alert
                $t->dateTime('done_at')->nullable();
                $t->string('done_how', 20)->nullable();                 // imported / no_transactions / skipped
                $t->unsignedBigInteger('done_by')->nullable();
                $t->string('note', 200)->nullable();
                $t->timestamps();
                $t->unique(['merchant_id', 'head_id', 'day']);
            });
        }
    }

    public function down() { /* nothing is dropped */ }
};
