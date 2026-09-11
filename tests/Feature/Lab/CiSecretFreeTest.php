<?php

namespace Tests\Feature\Lab;

use App\Lab\SecretFreeCi;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * No workflow in the lab names a secret (decision D1).
 *
 * The repo is PRIVATE and the org is on GitHub's Free plan, so an organisation
 * secret arrives here as an EMPTY STRING. A job that used one would not fail —
 * it would run with nothing, check nothing, and report green. Fake mode needs
 * no credentials, so the lab's CI has no reason to name one.
 */
class CiSecretFreeTest extends TestCase
{
    public function test_the_lab_has_ci_and_no_workflow_names_a_secret(): void
    {
        $workflows = SecretFreeCi::workflows(base_path());

        // Without a workflow, "secret-free" passes by there being nothing to read.
        $this->assertNotEmpty($workflows, 'the lab has no CI workflow at all');
        $this->assertSame([], SecretFreeCi::violations($workflows));
    }

    public function test_negative_control_a_workflow_naming_a_secret_is_caught(): void
    {
        $root = storage_path('framework/testing/ci-'.uniqid());
        File::ensureDirectoryExists("{$root}/.github/workflows");

        try {
            File::put("{$root}/.github/workflows/leak.yml", "jobs:\n  x:\n    steps:\n      - run: echo \"\${{ secrets.NPM_TOKEN }}\"\n");

            $violations = SecretFreeCi::violations(SecretFreeCi::workflows($root));

            $this->assertCount(1, $violations);
            $this->assertStringContainsString('leak.yml:4', $violations[0]);
            $this->assertStringContainsString('secrets.NPM_TOKEN', $violations[0]);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
