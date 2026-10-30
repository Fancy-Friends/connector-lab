/**
 * The run identity, derived on THIS lane from the graph — the conformance
 * case's derivation, `"lab" + sha256(canonicalJson(schema))[0:8]`.
 *
 * The PHP lane derives the same key (`PhpLane::runIdentityFor`) and sends it
 * with every run. This module exists so the Node lane does not merely take
 * PHP's word for it: `run.mjs` derives its own and refuses a run whose supplied
 * identity differs, because two lanes disagreeing on canonical JSON means they
 * send different idempotency keys for the same step, and nothing else in a
 * parity run would show it.
 *
 * `canonicalJson` is the definition fancy-conformance carries on the case at
 * `input.runIdentity.canonicalJson`, plus one rule the lab had to add and has
 * sent upstream: an EMPTY OBJECT canonicalises as `[]`. PHP's `json_decode`
 * into arrays — which the conformance loader itself uses — cannot tell `{}`
 * from `[]`, so a definition that distinguishes them is one PHP cannot
 * implement, and `[]` is the only spelling every runtime can reach.
 *
 * Run as a script it reads JSON on stdin — a bare schema, or a whole
 * `cases.json` with `--id <case id>` — and prints the identity, so a PHP test
 * can ask this runtime rather than quote a value somebody once computed.
 */
import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";

export function canonicalJson(value) {
  if (Array.isArray(value)) return `[${value.map(canonicalJson).join(",")}]`;
  if (value !== null && typeof value === "object") {
    const keys = Object.keys(value).sort((a, b) => (a < b ? -1 : a > b ? 1 : 0)); // UTF-16 code units
    if (keys.length === 0) return "[]";
    return `{${keys.map((k) => `${JSON.stringify(k)}:${canonicalJson(value[k])}`).join(",")}}`;
  }
  return JSON.stringify(value);
}

export function runIdentityFor(schema) {
  return `lab${createHash("sha256").update(canonicalJson(schema), "utf8").digest("hex").slice(0, 8)}`;
}

// Am I the entry point? Compared as resolved FILE PATHS. The URL this used to
// build by hand, `file:///` + argv[1], is right for a Windows `C:\…` path and
// becomes `file:////home/…` (four slashes) on Linux, so on CI the script ran
// nothing, printed nothing and exited 0.
if (process.argv[1] && fileURLToPath(import.meta.url) === resolve(process.argv[1])) {
  const input = JSON.parse(readFileSync(0, "utf8"));
  const at = process.argv.indexOf("--id");
  const schema =
    at === -1
      ? input
      : (input.cases ?? []).find((c) => c.id === process.argv[at + 1])?.input?.schema ??
        (() => {
          throw new Error(`no case ${process.argv[at + 1]} in the table on stdin`);
        })();
  process.stdout.write(runIdentityFor(schema));
}
