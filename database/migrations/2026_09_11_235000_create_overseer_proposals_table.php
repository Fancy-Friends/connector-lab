<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the Overseer PROPOSED — never what it did.
 *
 * The Overseer designs test workflows and stops. Accepting one is a separate,
 * human action that creates the flow, which is why `workflow_id` is nullable and
 * filled later rather than written at proposal time: an agent that can both
 * propose and enact has no reviewable step, and the step is the whole point.
 *
 * `spec_digest` freezes the brief. A proposal is an answer to a specific
 * question, and a brief that can be edited afterwards turns every proposal into
 * an answer to a question nobody can now read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overseer_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('batch', 32)->index();
            $table->string('planner', 64);
            $table->json('spec');
            $table->string('spec_digest', 64)->index();
            $table->string('title');
            $table->text('rationale');
            $table->json('graph');
            $table->string('graph_digest', 64);
            // What this proposal claims to cover, so a set of proposals can be
            // asked what it does NOT cover — the question a coverage tool exists
            // to answer and the one it is easiest to leave out.
            $table->json('covers');
            $table->string('status', 16)->default('proposed');
            $table->foreignId('workflow_id')->nullable();
            $table->text('decided_reason')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overseer_proposals');
    }
};
