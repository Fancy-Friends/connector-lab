<?php

namespace App\Http\Middleware;

use App\Lab\Overseer\Catalogue;
use App\Lab\Overseer\Planner;
use App\Models\OverseerBatch;
use App\Models\OverseerProposal;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            // Fortify sets a session `status` after actions like the password-reset email.
            //
            // The only flash the lab shares. Anything that has to survive a reload
            // — a parity verdict, a planning pass's refusals — is a ROW the page
            // reads, never a flash: a flash reaches Inertia only if something here
            // shares it, and shows once even then. Both mistakes were made and
            // both are fixed by not flashing findings at all.
            'status' => fn () => $request->session()->get('status'),
            // The Overseer, on EVERY page. A companion rather than a destination:
            // the moment somebody wants a sharper trial is the moment they are
            // reading a verdict, and a navigation costs them the thing they were
            // reacting to. The layout mounts a trigger and a flyout from this;
            // OverseerBriefTest asserts every lab page carries it, because
            // "remember to mount it" holds until someone adds a page.
            'overseer' => fn (): array => [
                'mode' => 'plan',
                // The planner that IS bound, asked — never a config value that
                // could name one thing while the container hands out another.
                'planner' => app(Planner::class)->name(),
                'awaitingReview' => OverseerProposal::query()->where('status', OverseerProposal::PROPOSED)->count(),
                'inFlight' => OverseerBatch::query()
                    ->whereIn('status', [OverseerBatch::QUEUED, OverseerBatch::RUNNING])
                    ->exists(),
                'latest' => (function (): ?array {
                    $batch = OverseerBatch::query()->withCount('proposals')->latest('id')->first();

                    return $batch === null ? null : [
                        'key' => $batch->key,
                        'status' => $batch->status,
                        'planner' => $batch->planner,
                        'proposals' => $batch->proposals_count,
                        'refused' => count($batch->refused ?? []),
                        'error' => $batch->error,
                        'intent' => (string) ($batch->spec['intent'] ?? ''),
                    ];
                })(),
                // What a brief can `@`-mention: exactly the action kinds this host
                // can run, so the picker offers nothing a pass would then refuse.
                'mentions' => array_values(array_map(
                    static fn (array $item): array => [
                        'id' => $item['kind'],
                        'name' => $item['serviceTitle'].' — '.$item['title'],
                        'kind' => 'connector',
                    ],
                    array_filter(Catalogue::describeConnectors(), static fn (array $item): bool => $item['role'] === 'action'),
                )),
            ],
        ];
    }
}
