<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_that_are_missing_or_not_allowed_have_a_way_back(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('This page could not be found')->assertSee('href="'.url('/dashboard').'"', false);

        $this->actingAs(User::factory()->gigWorker()->create())->get(route('employer.jobs.index'))
            ->assertForbidden()->assertSee('You do not have access to this page')->assertSee('Back to the app');
    }

    #[DataProvider('codes')]
    public function test_every_error_has_its_own_page(int $code, string $title, ?string $retry): void
    {
        config(['app.debug' => false]);
        Route::get('/broken', fn () => abort($code));

        $page = $this->get('/broken', ['referer' => url('/profile')])->assertStatus($code)->assertSeeInOrder([(string) $code, $title, 'Back to the app']);
        $retry ? $page->assertSeeInOrder(['href="'.url('/profile').'"', $retry], false) : $page->assertDontSee(url('/profile'));

        // Never a link to another website.
        $this->get('/broken', ['referer' => 'https://example.org/trap'])->assertDontSee('example.org');
    }

    /**
     * @return array<int, array{int, string, ?string}>
     */
    public static function codes(): array
    {
        return [
            [403, 'You do not have access to this page', null],
            [404, 'This page could not be found', null],
            [405, 'This request could not be completed', 'Go back'],
            [419, 'This page was open for too long', 'Reload the page'],
            [429, 'Too many attempts', 'Try again'],
            [500, 'A problem occurred on our side', 'Try again'],
            [503, 'The system is being updated', null],
        ];
    }
}
