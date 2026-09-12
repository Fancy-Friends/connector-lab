import { registerNodeKind } from '@particle-academy/fancy-flow/registry';
import { CONNECTOR_KINDS } from './connector-kinds.generated';

let registered = false;

/**
 * Put every installed connector's kinds in the editor's registry, once.
 *
 * Idempotent on purpose: this is called at module scope from the pages that need
 * it, and Inertia mounts a page component more than once over a session. A second
 * pass would be harmless but for the cost — and a guard is cheaper than knowing
 * whether it is.
 *
 * The LIST is generated (`php artisan lab:kinds:write`) from the index snapshot;
 * this function is the only hand-written part, so a provider that ships needs no
 * edit here.
 */
export function registerConnectorKinds(): number {
    if (registered) {
        return CONNECTOR_KINDS.length;
    }

    for (const kind of CONNECTOR_KINDS) {
        registerNodeKind(kind);
    }
    registered = true;

    return CONNECTOR_KINDS.length;
}
