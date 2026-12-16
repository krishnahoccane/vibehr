<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            if (! Schema::hasColumn('job_postings', 'use_default_workflow')) {
                $table->boolean('use_default_workflow')->default(true)->after('status');
            }
            if (! Schema::hasColumn('job_postings', 'custom_workflow')) {
                $table->json('custom_workflow')->nullable()->after('use_default_workflow');
            }
        });

        // Convert job_applications.status from fixed ENUM to VARCHAR(64) to support custom workflow stages
        if (Schema::hasTable('job_applications')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("ALTER TABLE `job_applications` MODIFY `status` VARCHAR(64) NOT NULL DEFAULT 'applied'");
            } else {
                Schema::table('job_applications', function (Blueprint $table) {
                    $table->string('status', 64)->default('applied')->change();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            if (Schema::hasColumn('job_postings', 'custom_workflow')) {
                $table->dropColumn('custom_workflow');
            }
            if (Schema::hasColumn('job_postings', 'use_default_workflow')) {
                $table->dropColumn('use_default_workflow');
            }
        });
    }
};
