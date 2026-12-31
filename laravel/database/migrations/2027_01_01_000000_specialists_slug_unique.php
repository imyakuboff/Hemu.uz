<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Vizitka manzillari (/u/slug) noyob bo'lishi kerak (Node: bootMigrations)
return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS ix_specialists_slug ON specialists(slug)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ix_specialists_slug');
    }
};
