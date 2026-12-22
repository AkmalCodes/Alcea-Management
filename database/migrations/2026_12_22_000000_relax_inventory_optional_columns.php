<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The add / edit forms always treated reorder level and storage location as
| optional, but the original table made them NOT NULL, so saving an item
| without them crashed. Reorder level now defaults to 0, location may be empty.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory', function (Blueprint $table) {
            $table->decimal('reorder_level', 8, 2)->default(0)->change();
            $table->string('storage_location')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('inventory', function (Blueprint $table) {
            $table->decimal('reorder_level', 8, 2)->default(null)->change();
            $table->string('storage_location')->nullable(false)->change();
        });
    }
};
