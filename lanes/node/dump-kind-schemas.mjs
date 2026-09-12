/**
 * Dump every installed connector kind's CONFIG SCHEMA as JSON, for the PHP side.
 *
 * Why this exists: the PHP kind is runtime-only by decision — it carries the
 * executor and the ports and no `configSchema` — so nothing on the PHP side can
 * answer "what does this node REQUIRE configured". The authoring surface lives in
 * the `-ui` packages, which are TypeScript.
 *
 * The Overseer needs that answer. Without it, it proposed 25 graphs carrying only
 * `mode: fake`, every one of which imported cleanly and then failed at run time on
 * `"playlistId" is required` — a proposal that cannot run is not a proposal.
 *
 * So the fact crosses the language boundary once, as generated data, rather than
 * being duplicated into a PHP list somebody maintains by hand.
 */
import { readFileSync } from "node:fs";
import { CONNECTOR_KINDS } from "../../resources/js/lib/connector-kinds.generated.ts";

const dumped = {};

for (const kind of CONNECTOR_KINDS) {
  dumped[kind.name] = {
    name: kind.name,
    aliases: kind.aliases ?? [],
    label: kind.label ?? null,
    // Only what the Overseer needs to fill a config: which keys exist, which are
    // required, what a plausible value looks like, and — for a select — what it
    // is allowed to be.
    fields: (kind.configSchema ?? []).map((field) => ({
      key: field.key,
      type: field.type,
      label: field.label ?? null,
      required: Boolean(field.required),
      example: field.example ?? null,
      default: field.default ?? null,
      options: (field.options ?? []).map((option) => option.value),
    })),
  };
}

process.stdout.write(JSON.stringify(dumped, null, 2));
