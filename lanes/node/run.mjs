/**
 * The Node lane's runner.
 *
 * Reads `{schema, initialInputs}` as JSON on stdin, runs the graph on
 * `@particle-academy/fancy-flow`, and writes one JSON object to stdout. Nothing
 * else may reach stdout — a stray `console.log` from a connector would corrupt
 * the answer, so anything this script wants to say goes to stderr.
 *
 * Every installed `-js` package is loaded and its kinds registered. Loading is
 * DERIVED from what is installed, exactly as the PHP lane's discovery is: a
 * connector added to package.json is on this lane at the next run, and neither
 * lane carries a list of providers that could disagree with the other.
 *
 * It is a separate PROCESS on purpose. Comparing two engines means running them
 * both, and an engine embedded in the same process as its comparison gets to
 * share state with it.
 */
import { readFileSync } from "node:fs";

/** Everything this run wants to say that is not the answer. */
const notes = [];
const logs = [];

function fail(error) {
  process.stdout.write(JSON.stringify({ ok: false, error: String(error?.message ?? error), logs, notes }));
  process.exit(0); // A lane REPORTS. A non-zero exit would be read as "the lane is broken".
}

async function main() {
  const payload = JSON.parse(readFileSync(0, "utf8") || "{}");
  const { schema, initialInputs = {}, run } = payload;

  if (!schema) fail("no schema was given on stdin");

  const { runFlow } = await import("@particle-academy/fancy-flow/engine");
  const { registerNodeKind } = await import("@particle-academy/fancy-flow/registry");
  const { importWorkflow } = await import("@particle-academy/fancy-flow/schema");

  // The connector kinds, from whatever is installed.
  const executors = { ...builtinExecutors() };
  for (const pkg of installedConnectorPackages()) {
    let flow;
    try {
      flow = await import(`${pkg}/flow`);
    } catch (e) {
      // Named, not swallowed: a package whose flow subpath cannot be loaded is a
      // kind this lane silently would not have, which is the shape that makes a
      // parity run compare two different sets of nodes.
      notes.push(`${pkg}/flow did not load: ${e.message}`);
      continue;
    }

    for (const [name, value] of Object.entries(flow)) {
      if (!name.endsWith("_RUNNABLE_KINDS") || !Array.isArray(value)) continue;
      for (const kind of value) {
        registerNodeKind(kind);
        // The engine resolves an executor by kind id AND by alias, so both are
        // bound here — a graph saved with the short alias must find the same
        // executor as one saved with the canonical id.
        for (const id of [kind.name, ...(kind.aliases ?? [])]) executors[id] = kind.executor;
      }
    }
  }

  const imported = importWorkflow(schema);
  if (!imported.ok) {
    fail(imported.issues.map((i) => `${i.nodeId ?? i.edgeId ?? "graph"}: ${i.message}`).join("; ") || "the graph did not import");
  }

  const started = process.hrtime.bigint();
  const result = await runFlow(
    imported.graph,
    executors,
    (event) => {
      if (event.type === "log") logs.push({ level: event.level ?? "info", message: event.message ?? "", nodeId: event.nodeId });
    },
    { initialInputs, ...(run ? { run } : {}) },
  );

  process.stdout.write(
    JSON.stringify({
      ok: result.ok,
      outputs: result.outputs ?? {},
      error: result.error ?? null,
      logs,
      notes,
      engineVersion: engineVersion(),
      durationMs: Number((process.hrtime.bigint() - started) / 1_000_000n),
    }),
  );
}

/**
 * The engine's own version, read off its package.json.
 *
 * By PATH, not by `require("…/package.json")`: the package does not export that
 * subpath, and the import throws — which reached the lane as a failed RUN rather
 * than as a missing version string.
 */
function engineVersion() {
  try {
    const path = new URL("../../node_modules/@particle-academy/fancy-flow/package.json", import.meta.url);
    return JSON.parse(readFileSync(path, "utf8")).version ?? null;
  } catch {
    return null;
  }
}

/**
 * The builtin executors, supplied by the HOST — which on this engine is us.
 *
 * An asymmetry between the twins, and worth knowing about rather than papering
 * over: `fancy-flow-php` SHIPS executors for its 22 builtins
 * (`Builtin::executors()`), while the TypeScript engine ships the kinds and
 * leaves every executor to the host. Reasonable for a library that runs in a
 * browser — `wait` and `webhook_out` need host decisions — but it means these
 * two functions are the LAB's implementation on this lane and the ENGINE's on
 * the PHP one.
 *
 * So they are kept to the minimum the parity graphs need, and each mirrors its
 * PHP counterpart line for line:
 *
 *   ManualTriggerExecutor::execute  →  return $ctx->inputs;
 *   OutputExecutor::execute         →  return $ctx->input('in', $ctx->inputs);
 *
 * If a parity run ever disagrees on a node of these two kinds, suspect this
 * function first — that is what this comment is for.
 */
function builtinExecutors() {
  const manual = (ctx) => ctx.inputs ?? {};
  const output = (ctx) => ctx.inputs?.in ?? ctx.inputs ?? {};

  const bind = {};
  for (const [bare, fn] of Object.entries({ manual_trigger: manual, output })) {
    bind[bare] = fn;
    bind[`@particle-academy/${bare}`] = fn;
  }

  return bind;
}

/**
 * The installed connector packages that can RUN a node — the `-js` ones.
 *
 * Read from package.json's dependencies rather than by scanning node_modules: the
 * manifest is what this app declares, and a stray transitive copy is not a
 * connector this lab installed.
 */
function installedConnectorPackages() {
  const manifest = JSON.parse(readFileSync(new URL("../../package.json", import.meta.url), "utf8"));
  return Object.keys({ ...manifest.dependencies, ...manifest.devDependencies })
    .filter((name) => name.startsWith("@particle-academy/") && name.endsWith("-js"))
    .sort();
}

main().catch(fail);
