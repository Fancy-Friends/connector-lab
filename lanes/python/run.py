"""The Python lane's runner.

Reads ``{"schema": ..., "initialInputs": ...}`` as JSON on stdin, runs the graph
on ``fancy-flow``, and writes ONE JSON object to stdout. Nothing else may reach
stdout — a stray ``print`` in a connector would corrupt the answer — so anything
this script wants to say goes to stderr or into ``notes``.

Every installed ``fancy_<slug>`` package is loaded and its kinds registered.
Derived from what is installed, exactly as the PHP lane's discovery is: a
connector added to the venv is on this lane at the next run, and no lane carries
a list of providers that could disagree with another's.
"""

from __future__ import annotations

import importlib
import json
import pkgutil
import sys
import time
from typing import Any

NOTES: list[str] = []
LOGS: list[dict[str, Any]] = []


def answer(payload: dict[str, Any]) -> None:
    """Write the one line of stdout this process is allowed, and stop."""
    sys.stdout.write(json.dumps(payload, default=str))
    sys.stdout.flush()
    # A lane REPORTS. A non-zero exit would be read as "the lane is broken"
    # rather than as "the run failed", and those are different findings.
    raise SystemExit(0)


def fail(error: object) -> None:
    answer({"ok": False, "error": str(error), "logs": LOGS, "notes": NOTES})


def engine_version() -> str | None:
    try:
        from importlib.metadata import version

        return version("fancy-flow")
    except Exception:  # noqa: BLE001 — a missing version is not worth failing a run over
        return None


def connector_modules() -> list[str]:
    """Installed ``fancy_<slug>`` packages, excluding the engine itself."""
    found = [
        module.name
        for module in pkgutil.iter_modules()
        if module.name.startswith("fancy_") and module.name not in {"fancy_flow", "fancy_connector_core"}
    ]
    return sorted(found)


def register_connectors(kinds: Any, executors: Any) -> int:
    """Register every installed connector's node kinds. Returns how many."""
    import fancy_flow as ff

    registered = 0

    for name in connector_modules():
        try:
            flow = importlib.import_module(f"{name}.flow")
        except ModuleNotFoundError:
            # NAMED, not swallowed. A connector package with no `flow` module
            # ships no node executors, so this lane simply does not have that
            # kind — and a kind missing from one lane is exactly the asymmetry
            # that makes a parity run compare two different sets of nodes.
            NOTES.append(f"{name} ships no flow module — its nodes cannot run on this lane")
            continue
        except Exception as error:  # noqa: BLE001
            NOTES.append(f"{name}.flow did not import: {error}")
            continue

        for attr in dir(flow):
            if not attr.endswith("RUNNABLE_KINDS"):
                continue
            for entry in getattr(flow, attr) or []:
                definition = entry.get("kind") if isinstance(entry, dict) else entry
                executor = entry.get("executor") if isinstance(entry, dict) else getattr(entry, "executor", None)
                if definition is None or executor is None:
                    continue
                kind = definition if isinstance(definition, ff.NodeKind) else ff.NodeKind.from_dict(definition)
                kinds.register(kind)
                # By id AND by alias: a graph saved with the short alias must find
                # the same executor as one saved with the canonical id.
                executors.bind(kind.name, executor)
                for alias in getattr(kind, "aliases", None) or []:
                    executors.bind(alias, executor)
                registered += 1

    return registered


def main() -> None:
    raw = sys.stdin.read()
    payload = json.loads(raw) if raw.strip() else {}
    schema = payload.get("schema")

    if not schema:
        fail("no schema was given on stdin")

    import fancy_flow as ff

    kinds = ff.builtin.register(with_structural=True)
    executors = ff.builtin.executors()
    register_connectors(kinds, executors)

    # STRICT, which is this engine's default — and the TypeScript engine's. A
    # document one lane accepts and another refuses is not one graph.
    imported = ff.import_workflow(schema, lenient=False, registry=kinds)

    if not imported.ok:
        fail(
            "; ".join(
                f"{getattr(issue, 'node_id', None) or getattr(issue, 'edge_id', None) or 'graph'}: {issue.message}"
                for issue in imported.issues
                if getattr(issue, "level", "error") == "error"
            )
            or "the graph did not import"
        )

    def on_event(event: Any) -> None:
        if getattr(event, "type", None) == "log":
            LOGS.append(
                {
                    "level": getattr(event, "level", None) or "info",
                    "message": getattr(event, "message", None) or "",
                    "nodeId": getattr(event, "node_id", None),
                }
            )

    started = time.perf_counter()
    result = ff.FlowRunner().run(
        imported.graph,
        executors,
        on_event,
        ff.RunOptions(initial_inputs=payload.get("initialInputs") or {}),
    )

    answer(
        {
            "ok": bool(result.ok),
            # Round-tripped through JSON so the shape matches what the other lanes
            # publish: a dataclass or a namedtuple would compare unequal to the
            # same value from Node for a reason that is about neither engine.
            "outputs": json.loads(json.dumps(result.outputs, default=_plain)),
            "error": getattr(result, "error", None),
            "logs": LOGS,
            "notes": NOTES,
            "engineVersion": engine_version(),
            "durationMs": int((time.perf_counter() - started) * 1000),
        }
    )


def _plain(value: object) -> object:
    """Whatever an executor returned, as JSON."""
    for attr in ("to_dict", "as_dict", "_asdict"):
        method = getattr(value, attr, None)
        if callable(method):
            return method()
    if hasattr(value, "__dict__"):
        return {k: v for k, v in vars(value).items() if not k.startswith("_")}
    return str(value)


if __name__ == "__main__":
    try:
        main()
    except SystemExit:
        raise
    except Exception as error:  # noqa: BLE001 — a lane reports; it does not traceback at its caller
        fail(error)
