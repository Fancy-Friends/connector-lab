"""The Python lane's runner.

Reads ``{"schema": ..., "initialInputs": ...}`` as JSON on stdin, runs the graph
on ``fancy-flow``, and writes ONE JSON object to stdout. Nothing else may reach
stdout — a stray ``print`` in a connector would corrupt the answer — so anything
this script wants to say goes to stderr or into ``notes``.

Connector kinds come from the ENGINE's own discovery —
``fancy_flow.load_installed_kinds`` over the
``[project.entry-points."fancy_flow.nodes"]`` group — so a connector added to the
venv is on this lane at the next run and no lane carries a list of providers that
could disagree with another's.
"""

from __future__ import annotations

import json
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


def installed_connector_distributions() -> list[str]:
    """Installed ``fancy-<slug>`` distributions, excluding the engine itself.

    Only used to say what is PRESENT but not discoverable. The engine decides
    what loads; this decides what to complain about.
    """
    from importlib.metadata import distributions

    names = {
        (dist.metadata["Name"] or "")
        for dist in distributions()
        if (dist.metadata["Name"] or "").startswith("fancy-")
    }
    return sorted(names - {"fancy-flow", "fancy-connector-core"})


def register_connectors(kinds: Any, executors: Any) -> int:
    """Register every installed connector's node kinds, through the ENGINE.

    ``fancy_flow.load_installed_kinds`` reads the
    ``[project.entry-points."fancy_flow.nodes"]`` group and calls each named
    module's ``register(kinds, executors)`` — the direct analogue of the PHP
    twin's ``<Service>Flow::register()``. One pass registers the kind AND binds
    its executor, so a kind cannot reach the editor with nothing behind it.

    This lane used to discover connectors itself by scanning ``pkgutil`` for
    ``fancy_*`` and importing ``<pkg>.flow``, which put the CONVENTION in the lane
    instead of the engine — the same inversion as writing the builtin executors
    here. ``fancy-flow`` 0.19.0 made it the engine's, so the scan is gone.

    Both registries are passed EXPLICITLY, per the loader's own docstring: its
    defaults fill a shared catalogue and a fresh executor registry, and bindings
    made into a registry the run never consults are bindings that do nothing,
    silently.
    """
    import fancy_flow as ff

    result = ff.load_installed_kinds(kinds, executors)

    # Failures are REPORTED, one per package. The engine collects rather than
    # swallowing them for the same reason this lane refuses to skip: a discovery
    # pass that catches ImportError and carries on turns "this connector is
    # broken" into "this connector is absent", and absent reads as fine.
    for name, error in (result.failed or {}).items():
        NOTES.append(f"{name} failed to register: {error}")

    # And what is installed but exposes no entry point at all — the state every
    # `fancy-<slug>` is in until the flow modules are emitted. Invisible to the
    # loader, because a package that declares nothing is indistinguishable from a
    # package that is not there.
    for dist in installed_connector_distributions():
        if dist.replace("-", "_") not in {loaded.replace("-", "_") for loaded in result.loaded}:
            NOTES.append(f"{dist} declares no fancy_flow.nodes entry point — its nodes cannot run on this lane")

    return len(result.loaded)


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
        # `run` is the identity the HOST derives from the graph, shared by every
        # lane. Some connectors refuse to write without one, and the engine
        # deliberately does not default it: a minted-per-call key changes on every
        # retry, which is what an idempotency key exists to prevent.
        ff.RunOptions(
            initial_inputs=payload.get("initialInputs") or {},
            run=ff.RunIdentity.from_value(payload["run"]) if payload.get("run") else None,
        ),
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
