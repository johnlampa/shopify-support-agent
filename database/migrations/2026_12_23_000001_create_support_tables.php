<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('refund_limit')->default(0);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('status')->index();
            $table->string('source');
            $table->string('name');
            $table->string('email')->index();
            $table->string('order_number')->nullable();
            $table->json('order_facts')->nullable();
            $table->text('draft')->nullable();
            $table->json('draft_problems')->nullable();
            $table->string('handover_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('ticket_id')->constrained()->cascadeOnDelete();
            $table->boolean('from_customer');
            $table->string('author');
            $table->text('body');
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('refund_proposals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('order_number')->index();
            $table->json('quantities');
            $table->string('reason');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('status')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('request')->nullable();
            $table->string('request_key')->nullable();
            $table->string('store_refund_id')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('actor')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('ai_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('ticket_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 12, 6)->default(0);
            $table->unsignedInteger('latency_ms');
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('workflow_errors', function (Blueprint $table) {
            $table->id();
            $table->string('workflow');
            $table->string('node')->nullable();
            $table->string('message', 1000);
            $table->string('execution_id')->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('sandbox_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('order_id')->index();
            $table->json('quantities');
            $table->unsignedBigInteger('amount');
        });
    }

    public function down(): void
    {
        foreach (['sandbox_refunds', 'workflow_errors', 'ai_runs', 'ticket_events', 'refund_proposals', 'messages', 'tickets'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('refund_limit'));
    }
};
