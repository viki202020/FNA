<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A login can work on up to three companies (for example a group). Each company is a set of books of its own; this links a login to the extra ones. */
return new class extends Migration {
    public function up()
    {
        if (!Schema::hasTable('login_companies')) {
            Schema::create('login_companies', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('login_id');
                $t->unsignedBigInteger('company_id');
                $t->timestamps();
                $t->unique(['login_id', 'company_id']);
            });
        }
    }

    public function down() { /* nothing is dropped */ }
};
