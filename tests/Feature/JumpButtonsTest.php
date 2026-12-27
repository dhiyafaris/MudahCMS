<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JumpButtonsTest extends TestCase
{
    use RefreshDatabase;

    /** admin.js makes a button only for a section with both an id and a name. */
    private function sections(User $user, string $route): array
    {
        $html = $this->actingAs($user)->get(route($route))->assertOk()->assertSee('data-jump-nav', false)->getContent();
        $named = preg_match_all('/<[^>]*\sdata-jump="([^"]+)"/', $html, $tags);
        $this->assertSame($named, preg_match_all('/<[^>]*\sid="([^"]+)"[^>]*\sdata-jump="/', $html, $ids), 'A section has no id.');
        foreach ($ids[1] as $id) {
            $this->assertSame(1, substr_count($html, ' id="'.$id.'"'), "The id {$id} is used twice.");
        }
        $this->assertStringNotContainsString('cms.jump.', $html);

        return $tags[1];
    }

    public function test_long_admin_pages_name_their_sections(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        // System & Backup has three more on a real site: the tests keep their database in memory, so its backup sections are off.
        foreach (['admin.settings.edit' => 9, 'admin.system.index' => 6, 'admin.design.customize' => 5, 'admin.ai-themes.index' => 8] as $route => $count) {
            $this->assertCount($count, $this->sections($admin, $route), $route);
        }

        // An editor gets no buttons for the Super Admin sections.
        $editor = User::factory()->create(['role' => User::ROLE_EDITOR, 'is_active' => true]);
        $this->assertCount(5, $this->sections($editor, 'admin.settings.edit'));
    }
}
