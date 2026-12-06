<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();   // aparece en la URL: /tienda-norte
            $table->string('name', 120);
            $table->string('plan', 20)->default('basico');
            $table->string('primary_color', 7)->default('#2563eb'); // personalización visual por tienda
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_plan_check CHECK (plan IN ('basico','pro'))");
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_slug_format CHECK (slug ~ '^[a-z0-9-]+$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
