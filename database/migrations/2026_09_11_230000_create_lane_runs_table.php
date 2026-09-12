<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One lane's answer for one graph — the parity ledger.
 *
 * The engine already records runs (`fancy_flow_workflow_runs`), and this is not
 * a second copy of that: the engine's table knows PHP runs, because the engine IS
 * the PHP one. Nothing in it can record what the Node or Python engine said about
 * the same document, which is the only fact this table holds.
 *
 * Two columns carry the whole discipline:
 *
 *  - `graph_digest` — a lane is judged against the graph it actually ran, so an
 *    edit mid-comparison cannot make two lanes look like they disagreed.
 *  - `engine_version` — "the lanes agreed" is a claim about two specific engines,
 *    and one that cannot name them is not reproducible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lane_runs', function (Blueprint $table) {
            $table->id();
            $table->string('batch', 32)->index();       // one parity check across every lane
            $table->foreignId('workflow_id')->nullable();
            $table->string('graph', 120);               // the parity graph's name, or the flow's
            $table->string('graph_digest', 64);
            $table->string('lane', 16);
            $table->string('engine', 120);
            $table->string('engine_version')->nullable();
            $table->boolean('ok');
            $table->json('outputs')->nullable();
            $table->json('logs')->nullable();
            $table->text('error')->nullable();
            $table->json('golden_failures')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
            $table->index(['graph', 'lane']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lane_runs');
    }
};
