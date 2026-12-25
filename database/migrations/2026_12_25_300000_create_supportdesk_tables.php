<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('users', function (Blueprint $table) {
   $table->string('role')->default('customer')->index();
   $table->timestamp('last_seen_at')->nullable();
  });
  Schema::create('conversations', function (Blueprint $table) {
   $table->id();
   $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
   $table->foreignId('assigned_agent_id')->nullable()->constrained('users')->nullOnDelete();
   $table->string('subject');
   $table->string('category')->default('general');
   $table->string('status')->default('open')->index();
   $table->string('priority')->default('normal')->index();
   $table->timestamp('sla_due_at')->nullable();
   $table->timestamp('first_response_at')->nullable();
   $table->timestamp('resolved_at')->nullable();
   $table->timestamp('last_message_at')->nullable();
   $table->timestamps();
  });
  Schema::create('messages', function (Blueprint $table) {
   $table->id();
   $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
   $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
   $table->text('body')->nullable();
   $table->boolean('is_internal_note')->default(false);
   $table->timestamp('read_at')->nullable();
   $table->timestamps();
  });
  Schema::create('attachments', function (Blueprint $table) {
   $table->id();
   $table->foreignId('message_id')->constrained()->cascadeOnDelete();
   $table->string('path');
   $table->string('original_name');
   $table->string('mime_type')->nullable();
   $table->unsignedBigInteger('size')->default(0);
   $table->timestamps();
  });
  Schema::create('canned_replies', function (Blueprint $table) {
   $table->id();
   $table->string('title');
   $table->text('body');
   $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
   $table->timestamps();
  });
 }
 public function down(): void {
  Schema::dropIfExists('canned_replies');
  Schema::dropIfExists('attachments');
  Schema::dropIfExists('messages');
  Schema::dropIfExists('conversations');
  Schema::table('users', function (Blueprint $table) { $table->dropColumn(['role','last_seen_at']); });
 }
};
