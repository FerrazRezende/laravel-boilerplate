<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Tests\TestCase;

/**
 * Octane keeps one application instance across requests, so anything left on
 * it by one request is read by the next user served by that worker.
 */
class OctaneStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_locale_of_a_previous_user_does_not_leak_into_the_next_request(): void
    {
        $user = User::factory()->create(['locale' => 'es']);

        $this->actingAs($user)->get('/dashboard');
        $this->assertSame('es', app()->getLocale());

        auth()->forgetGuards();
        $this->flushSession();

        $this->get('/login');

        $this->assertSame(config('app.locale'), app()->getLocale());
    }

    public function test_previous_user_is_not_shared_with_a_guest_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertOk();

        auth()->forgetGuards();
        $this->flushSession();

        $this->get('/login')->assertInertia(fn ($page) => $page->where('auth.user', null));
    }

    public function test_application_code_declares_no_static_properties(): void
    {
        $offenders = [];
        $roots = array_merge([base_path('app')], glob(base_path('Modules/*/app')) ?: []);

        foreach ($roots as $root) {
            foreach ($this->phpFiles($root) as $file) {
                $found = preg_match_all('/^\s*(?:public|protected|private)\s+static\s+(?!function)[^;]*\$\w+/m', file_get_contents($file), $matches);

                if ($found === 0) {
                    continue;
                }

                $offenders[$file] = $matches[0];
            }
        }

        // Providers' $shouldDiscoverEvents is framework configuration, not request state.
        $offenders = array_filter(
            array_map(fn ($lines) => array_filter($lines, fn ($line) => ! str_contains($line, 'shouldDiscoverEvents')), $offenders),
        );

        $this->assertSame([], $offenders, 'Static properties survive across requests under Octane.');
    }

    /**
     * @return iterable<string>
     */
    private function phpFiles(string $root): iterable
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }
}
