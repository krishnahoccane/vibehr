<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('title', 160);
            $table->string('slug', 180)->unique();
            $table->string('department', 100)->index();
            $table->string('location', 120);
            $table->enum('employment_type', ['full_time', 'part_time', 'contract', 'internship'])->default('full_time');
            $table->enum('work_mode', ['onsite', 'hybrid', 'remote'])->default('hybrid');
            $table->string('salary_range', 100)->nullable();
            $table->unsignedSmallInteger('openings')->default(1);
            $table->text('summary');
            $table->longText('description');
            $table->longText('requirements');
            $table->enum('status', ['active', 'inactive'])->default('active')->index();
            $table->date('closes_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_code', 32)->unique();
            $table->foreignId('job_posting_id')->constrained('job_postings')->cascadeOnDelete();
            $table->string('full_name', 140);
            $table->string('email', 160)->index();
            $table->string('mobile_number', 24)->index();
            $table->boolean('mobile_verified')->default(false);
            $table->string('firebase_uid', 128)->nullable();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->unsignedTinyInteger('experience_years')->default(0);
            $table->string('current_company', 140)->nullable();
            $table->string('expected_salary', 80)->nullable();
            $table->string('portfolio_url', 255)->nullable();
            $table->string('resume_path', 255)->nullable();
            $table->text('cover_letter')->nullable();
            $table->enum('status', [
                'applied',
                'screening',
                'interview_scheduled',
                'technical_round',
                'offer_extended',
                'hired',
                'rejected',
                'withdrawn',
            ])->default('applied')->index();
            $table->dateTime('interview_at')->nullable();
            $table->string('interview_location', 180)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['job_posting_id', 'mobile_number'], 'unique_job_applicant_mobile');
        });

        Schema::create('application_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('notes')->nullable();
            $table->boolean('visible_to_candidate')->default(true);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 60)->index();
            $table->string('key', 120)->unique();
            $table->text('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('application_status_histories');
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_postings');
    }
};
