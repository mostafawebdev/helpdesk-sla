<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->nullable()->unique();
            $table->string('subject', 160);
            $table->text('body');
            $table->string('requester_name', 120);
            $table->string('requester_email', 160);
            $table->string('status', 20)->default('open');
            $table->string('priority', 20)->default('normal');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();

            // Snapshotted from the policy at creation: editing a policy later
            // must not move the deadline on tickets already running.
            $table->unsignedSmallInteger('first_response_minutes');
            $table->unsignedSmallInteger('resolution_minutes');
            $table->timestamp('first_response_due_at');
            $table->timestamp('resolution_due_at');
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'resolution_due_at']);
            $table->index('assignee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
