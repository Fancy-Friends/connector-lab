<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One planning pass, as a ROW rather than a return value.
 *
 * Two reasons, and the first is the one that matters:
 *
 * A planning pass is queued, never run in the request. The coverage planner
 * already runs 28 fake-mode graphs (~5s); a model-backed one is slower still,
 * and a hosted PHP site is served by a small number of workers — Prism's lab was
 * taken down for minutes by exactly this, one broad question holding the only
 * worker while every other request got an empty body. So a POST creates this row,
 * dispatches a job, and returns; the page polls the row.
 *
 * And the gaps a pass reports — what was asked for and not covered, what the
 * batch does not touch at all, what was designed and REFUSED with the connector's
 * own reason — were flashed to the session, which meant they reached the page
 * once and were gone on refresh. The refusals are the interesting half of a
 * pass, and a finding that vanishes on reload is a finding nobody reads twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overseer_batches', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();       // what overseer_proposals.batch points at
            $table->string('planner', 64);
            $table->json('spec');
            $table->string('spec_digest', 64)->index();
            $table->string('status', 16)->default('queued');
            $table->json('uncovered')->nullable();
            $table->json('outside_brief')->nullable();
            $table->json('refused')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overseer_batches');
    }
};
