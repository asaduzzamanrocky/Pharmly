<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What an agent proposes. Nothing here changes stock, money or orders until a person approves it.
        Schema::create('agent_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('agent', 40)->index();                    // reorder, expiry, prescription_reader, order_assistant, customer_chat, weekly_report
            $table->string('type', 40);                              // what approving does, e.g. create_purchase_order
            $table->string('status', 12)->default('proposed')->index(); // proposed, approved, rejected, done, failed
            $table->string('title');
            $table->text('summary')->nullable();                     // plain-language explanation for the person deciding
            $table->json('input')->nullable();                       // what the agent looked at
            $table->json('proposal')->nullable();                    // the action that will run on approval
            $table->json('result')->nullable();                      // what approval did
            $table->nullableMorphs('subject');
            $table->string('dedupe_key', 120)->nullable()->index();  // one open proposal per thing
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        // Important actions by people, agents and the system. Rows are only ever added.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor', 10)->default('user');            // user, agent, system
            $table->string('actor_name', 60)->nullable();            // the agent's name for agent actions
            $table->string('action', 60)->index();                   // e.g. agent.llm_call, agent.approved, order.refunded
            $table->nullableMorphs('subject');
            $table->string('description')->nullable();
            $table->json('meta')->nullable();
            $table->unsignedInteger('tokens_in')->nullable();
            $table->unsignedInteger('tokens_out')->nullable();
            $table->decimal('cost', 12, 6)->nullable();              // in USD, from the configured token prices
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('agent_tasks');
    }
};
