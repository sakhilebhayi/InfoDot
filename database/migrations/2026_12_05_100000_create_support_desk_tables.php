<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The support desk behind the contact page. An enquiry is saved before anything is sent, so a mail server that is down never loses one; each
 * message in its thread, each attachment and each thing a person did to it are rows of their own. (The business inbox's `enquiries` is a different
 * thing: a customer writing to a business. These tables are InfoDot's own.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();
            $table->string('submission_token', 64)->unique();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->index();
            $table->string('business_name', 120)->nullable();
            $table->string('account_email', 190)->nullable();
            $table->string('department', 40)->index();
            $table->string('routed_to', 40)->index();
            $table->string('platform', 40)->nullable()->index();
            $table->string('subject', 150)->nullable();
            $table->text('message');
            $table->string('status', 24)->default('received')->index();
            $table->unsignedInteger('assigned_to')->nullable();
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
            $table->string('department_mail', 16)->default('pending');
            $table->string('confirmation_mail', 16)->default('pending');
            $table->unsignedSmallInteger('mail_attempts')->default(0);
            $table->string('last_mail_problem', 120)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_enquiry_id')->constrained()->cascadeOnDelete();
            $table->string('author_kind', 12);   // person, staff
            $table->unsignedInteger('author_user_id')->nullable();
            $table->foreign('author_user_id')->references('id')->on('users')->nullOnDelete();
            $table->boolean('internal')->default(false);   // a staff note: never shown to the person
            $table->text('body');
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->index(['support_enquiry_id', 'internal']);
        });

        Schema::create('support_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('support_message_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('original_name', 190);
            $table->string('stored_name', 80)->unique();
            $table->string('mime', 80);
            $table->unsignedInteger('size');
            $table->string('sha256', 64);
            $table->timestamps();
        });

        Schema::create('support_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_enquiry_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('actor_user_id')->nullable();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('type', 40);
            $table->json('detail')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['support_enquiry_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_events');
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_enquiries');
    }
};
