<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hrms_forms')) {
            Schema::create('hrms_forms', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('slug', 160)->unique();
                $table->string('category', 50)->default('custom');
                $table->text('description')->nullable();
                $table->string('status', 20)->default('active');
                $table->boolean('is_system')->default(false);
                $table->json('fields_json')->nullable();
                $table->json('submission_settings_json')->nullable();
                $table->json('confirmations_json')->nullable();
                $table->json('notifications_json')->nullable();
                $table->json('workflow_settings_json')->nullable();
                $table->json('incoming_webhooks_json')->nullable();
                $table->json('dashboard_display_json')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('form_entries')) {
            Schema::create('form_entries', function (Blueprint $table) {
                $table->id();
                $table->string('entry_code', 40)->unique();
                $table->foreignId('form_id')->constrained('hrms_forms')->cascadeOnDelete();
                $table->foreignId('job_posting_id')->nullable()->constrained('job_postings')->nullOnDelete();
                $table->foreignId('job_application_id')->nullable()->constrained('job_applications')->nullOnDelete();
                $table->unsignedBigInteger('parent_entry_id')->nullable()->index();
                $table->foreignId('submitter_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('submitter_name', 160)->nullable();
                $table->string('submitter_email', 180)->nullable();
                $table->json('data_json')->nullable();
                $table->string('workflow_status', 40)->default('in_progress')->index();
                $table->string('current_step_id', 80)->nullable();
                $table->string('current_step_name', 160)->nullable();
                $table->string('current_step_type', 40)->nullable();
                $table->json('assigned_role_slugs_json')->nullable();
                $table->json('assigned_user_ids_json')->nullable();
                $table->timestamp('step_started_at')->nullable();
                $table->timestamp('step_due_at')->nullable();
                $table->timestamp('step_expires_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('workflow_activity_logs')) {
            Schema::create('workflow_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('form_entry_id')->constrained('form_entries')->cascadeOnDelete();
                $table->string('step_id', 80)->nullable();
                $table->string('step_name', 160)->nullable();
                $table->string('step_type', 40)->nullable();
                $table->string('event_type', 60)->index();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_name', 160)->default('Workflow Engine');
                $table->string('status', 20)->default('info');
                $table->text('notes')->nullable();
                $table->json('meta_json')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('job_postings') && ! Schema::hasColumn('job_postings', 'application_form_id')) {
            Schema::table('job_postings', function (Blueprint $table) {
                $table->unsignedBigInteger('application_form_id')->nullable()->index()->after('custom_workflow');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_activity_logs');
        Schema::dropIfExists('form_entries');
        Schema::dropIfExists('hrms_forms');
    }
};
