<?php

namespace Tests\Feature\Lab;

use App\Lab\Provenance;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The lab installs what SHIPPED — never a local checkout of it.
 *
 * Dogfooding means installing the published artifact. A path repository into
 * a connector checkout would run source nobody can install, and the class of
 * defect a published install finds — packaging, a missing file, an export that
 * is not there — would be invisible here, exactly as it was to the connector
 * repos' own suites.
 */
class PublishedNotLocalTest extends TestCase
{
    public function test_no_dependency_resolves_from_the_local_disk(): void
    {
        $this->assertSame([], Provenance::localDependencies(base_path()));
    }

    public function test_negative_control_a_path_repository_and_a_file_dependency_are_both_caught(): void
    {
        $root = storage_path('framework/testing/provenance-'.uniqid());
        File::ensureDirectoryExists($root);

        try {
            File::put("{$root}/composer.json", json_encode([
                'repositories' => [['type' => 'path', 'url' => '../weaver.agi/repos/stripe']],
                'require' => ['particle-academy/stripe-php' => '*'],
            ]));
            File::put("{$root}/package.json", json_encode([
                'dependencies' => ['@particle-academy/stripe-ui' => 'file:../weaver.agi/repos/stripe/packages/ui'],
            ]));

            $problems = Provenance::localDependencies($root);

            $this->assertCount(2, $problems, implode(' | ', $problems));
            $this->assertStringContainsString('path', $problems[0]);
            $this->assertStringContainsString('@particle-academy/stripe-ui', $problems[1]);
        } finally {
            File::deleteDirectory($root);
        }

        $this->assertDirectoryDoesNotExist($root, 'the negative control left its fixture behind');
    }
}
