<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Lab\ConnectorIndex;
use App\Lab\InstalledPackages;
use App\Lab\RiggingDocs;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Docs Library — every document rendered IN the lab, through react-fancy.
 *
 * Connector docs are read from the INSTALLED package at request time: they live
 * in the connector repos and ship with them (D3), so the lab shows exactly what
 * a host that installed the package would read, and carries no copy of its own.
 */
final class DocsController extends Controller
{
    public function index(): Response
    {
        $installed = $this->installed();

        $connectors = [];
        foreach (ConnectorIndex::fromSnapshot()->providers() as $provider) {
            $package = $provider['packages']['php']['name'];
            $connectors[] = [
                'service' => $provider['service'],
                'title' => $provider['title'],
                'domain' => $provider['domain'],
                'package' => $package,
                'version' => $installed->version($package),
            ];
        }

        $rigging = RiggingDocs::index();

        return Inertia::render('docs/Index', [
            'connectors' => $connectors,
            'rigging' => array_map(
                static fn (array $d): array => ['name' => $d['name'], 'title' => $d['title'], 'from' => $d['from']],
                $rigging['documents'],
            ),
            'riggingSource' => ['commit' => $rigging['commit'], 'exportedAt' => $rigging['exportedAt']],
        ]);
    }

    public function connector(string $service): Response
    {
        $provider = ConnectorIndex::fromSnapshot()->providers()[$service] ?? null;
        abort_if($provider === null, 404);

        $package = $provider['packages']['php']['name'];
        $file = base_path("vendor/{$package}/README.md");
        abort_unless(is_file($file), 404, "{$package} is installed without a README");

        return Inertia::render('docs/Show', [
            'title' => $provider['title'],
            'markdown' => (string) file_get_contents($file),
            'source' => "{$package} {$this->installed()->version($package)} — the README the installed package ships",
            'back' => ['href' => '/docs', 'label' => 'Docs Library'],
        ]);
    }

    public function rigging(string $name): Response
    {
        $document = RiggingDocs::find($name);
        abort_if($document === null, 404);

        $index = RiggingDocs::index();

        return Inertia::render('docs/Show', [
            'title' => $document['title'],
            'markdown' => RiggingDocs::markdown($document['name']),
            'source' => "weaver.agi/{$document['from']}".($index['commit'] ? ' @ '.substr($index['commit'], 0, 7) : ''),
            'back' => ['href' => '/docs', 'label' => 'Docs Library'],
        ]);
    }

    private function installed(): InstalledPackages
    {
        return InstalledPackages::fromLocks(base_path('composer.lock'), base_path('package-lock.json'));
    }
}
