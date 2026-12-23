<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class InstallableAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manifest_has_what_a_phone_needs_to_install_the_app(): void
    {
        $this->get('/manifest.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJson([
                'start_url' => '/dashboard',
                'scope' => '/',
                'display' => 'standalone',
                'lang' => 'pt-PT',
                'description' => 'As tarefas da casa como um jogo de pontos.',
            ]);
    }

    public function test_the_name_comes_from_the_configuration(): void
    {
        config(['app.name' => 'Outro nome']);

        $this->get('/manifest.webmanifest')
            ->assertJson(['name' => 'Outro nome', 'short_name' => 'Outro nome']);

        $this->get(route('login'))
            ->assertSee('<meta name="apple-mobile-web-app-title" content="Outro nome">', false);
    }

    public function test_the_manifest_starts_no_session(): void
    {
        $response = $this->get('/manifest.webmanifest');

        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_every_icon_exists_in_the_size_it_says(): void
    {
        $icons = $this->get('/manifest.webmanifest')->json('icons');

        $this->assertEqualsCanonicalizing(
            ['192x192 any', '512x512 any', '512x512 maskable'],
            array_map(fn (array $icon) => "{$icon['sizes']} {$icon['purpose']}", $icons),
        );

        foreach ([...$icons, ['src' => '/apple-touch-icon.png', 'sizes' => '180x180']] as $icon) {
            $size = getimagesize(public_path($icon['src']));

            $this->assertIsArray($size, $icon['src']);
            $this->assertSame($icon['sizes'], "{$size[0]}x{$size[1]}", $icon['src']);
            $this->assertSame('image/png', $size['mime'], $icon['src']);
        }
    }

    public function test_pages_link_the_manifest_and_reach_the_edges_of_the_screen(): void
    {
        $this->get(route('login'))
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false)
            ->assertSee('viewport-fit=cover', false);
    }

    public function test_the_start_page_is_hoje_or_the_sign_in_page(): void
    {
        $startUrl = $this->get('/manifest.webmanifest')->json('start_url');

        $this->get($startUrl)->assertRedirect(route('login'));

        $this->actingAs(Member::factory()->admin()->create()->user)
            ->get($startUrl)
            ->assertOk();
    }

    public function test_a_remembered_person_is_still_signed_in_after_the_session_ends(): void
    {
        $user = Member::factory()->admin()->create()->user;
        $cookie = Auth::guard('web')->getRecallerName();

        $value = $this->signIn($user, ['remember' => 'on'])->getCookie($cookie)?->getValue();
        $this->assertNotNull($value);
        $this->endSession();

        $this->withCookie($cookie, $value)->get(route('dashboard'))->assertOk();
    }

    public function test_a_person_who_is_not_remembered_signs_in_again(): void
    {
        $user = Member::factory()->admin()->create()->user;

        $this->signIn($user)->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $this->endSession();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    /**
     * @param  array<string, string>  $extra
     * @return TestResponse<Response>
     */
    private function signIn(User $user, array $extra = [])
    {
        return $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', ...$extra])
            ->assertRedirect(route('dashboard', absolute: false));
    }

    private function endSession(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
    }
}
