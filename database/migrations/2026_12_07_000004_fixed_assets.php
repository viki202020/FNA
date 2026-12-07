<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fixed asset register, and a record of each year's depreciation posted to the books. Nothing is deleted. */
return new class extends Migration {
    public function up()
    {
        if (!Schema::hasTable('fixed_assets')) {
            Schema::create('fixed_assets', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('merchant_id')->index();
                $t->string('name', 150);
                $t->string('category', 40)->nullable();
                $t->date('purchase_date')->nullable();
                $t->date('use_date');                       // put to use: depreciation starts here
                $t->decimal('cost', 15, 2);
                $t->decimal('residual_pct', 5, 2)->default(5);   // Companies Act: normally not more than 5% of cost
                $t->decimal('life_years', 6, 2);                 // Schedule II useful life
                $t->string('it_block', 60);                      // Income-tax block
                $t->decimal('it_rate', 5, 2);                    // % on written-down value
                $t->date('disposed_date')->nullable();
                $t->decimal('disposal_value', 15, 2)->nullable();
                $t->string('notes', 300)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('fixed_asset_runs')) {
            Schema::create('fixed_asset_runs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('merchant_id')->index();
                $t->unsignedSmallInteger('fy_start');            // 2024 for 2024-25
                $t->unsignedBigInteger('voucher_id');
                $t->decimal('amount', 15, 2);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down() { /* nothing is dropped */ }
};
