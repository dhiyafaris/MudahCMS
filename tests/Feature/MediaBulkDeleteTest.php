<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MediaBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->folder = 'uploads/bulk-'.uniqid();
        File::ensureDirectoryExists(public_path($this->folder));
        Media::query()->delete();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path($this->folder));
        parent::tearDown();
    }

    private function photo(string $name): Media
    {
        File::put(public_path("{$this->folder}/{$name}"), 'x');

        return Media::create(['filename' => $name, 'original_name' => $name, 'path' => "{$this->folder}/{$name}", 'mime_type' => 'image/jpeg', 'size' => 1]);
    }

    private function useOnPage(Media $photo): void
    {
        Page::create(['title' => 'About', 'slug' => 'about-'.$photo->id, 'body' => '<img src="/'.$photo->path.'">', 'status' => Page::STATUS_PUBLISHED]);
    }

    private function deleteSelected(array $data)
    {
        return $this->actingAs($this->admin)->delete(route('admin.media.destroy-selected'), $data);
    }

    public function test_only_the_ticked_photos_and_their_files_go(): void
    {
        [$a, $b, $kept] = [$this->photo('a.jpg'), $this->photo('b.jpg'), $this->photo('kept.jpg')];
        $this->deleteSelected(['ids' => [$a->id, (string) $b->id, $b->id]])
            ->assertRedirect(route('admin.media.index'))->assertSessionHas('success', trans_choice('cms.media.deleted', 2));
        $this->assertSame([$kept->id], Media::query()->pluck('id')->all());
        $this->assertSame(['kept.jpg'], array_map(fn ($file) => $file->getFilename(), File::files(public_path($this->folder))));

        // Two people at once, or a double click: the second finds nothing left.
        $this->deleteSelected(['ids' => [$a->id, $b->id]])->assertSessionHas('success', trans_choice('cms.media.deleted', 0));
        $this->assertSame(1, Media::query()->count());
    }

    public function test_photos_in_use_stop_the_whole_delete_until_the_owner_chooses(): void
    {
        [$used, $free] = [$this->photo('used.jpg'), $this->photo('free.jpg')];
        $this->useOnPage($used);
        $ids = [$used->id, $free->id];

        $this->followingRedirects()->deleteSelected(['ids' => $ids])->assertOk()
            ->assertSee('used.jpg')->assertSee(__('cms.media.used_page', ['name' => 'About']))
            ->assertSee(__('cms.media.delete_unused', ['count' => 1]))->assertSee(__('cms.media.delete_all_anyway', ['count' => 2]));
        $this->assertSame(2, Media::query()->count());

        // "Only the ones not in use" checks again: a photo may have been put on a page since.
        $this->useOnPage($free);
        $this->deleteSelected(['ids' => [$free->id]])->assertSessionHas('media_in_use');
        $this->assertSame(2, Media::query()->count());

        $this->deleteSelected(['ids' => $ids, 'confirm_in_use' => '1'])->assertSessionHas('success');
        $this->assertSame(0, Media::query()->count());
    }

    public function test_bad_input_deletes_nothing(): void
    {
        $photo = $this->photo('a.jpg');
        foreach ([[], ['ids' => []], ['ids' => $photo->id], ['ids' => ['x']], ['ids' => [[$photo->id]]], ['ids' => [$photo->id, '1 OR 1=1']], ['ids' => range(1, 25)]] as $bad) {
            $this->deleteSelected($bad)->assertSessionHasErrors();
        }
        $this->deleteSelected(['ids' => [$photo->id], 'page' => ['x'], 'confirm_in_use' => ['x']])->assertRedirect();
        $this->assertSame(0, Media::query()->count());

        $photo = $this->photo('b.jpg');
        auth()->logout();
        $this->delete(route('admin.media.destroy-selected'), ['ids' => [$photo->id]])->assertRedirect(route('login'));
        $this->assertNotNull($photo->fresh());
    }

    public function test_the_library_stays_on_the_same_page_or_the_last_one_left(): void
    {
        $ids = array_map(fn ($i) => $this->photo("p{$i}.jpg")->id, range(1, 26));
        $this->deleteSelected(['ids' => [$ids[0]], 'page' => 2])->assertRedirect(route('admin.media.index', ['page' => 2]));
        $this->deleteSelected(['ids' => [$ids[1]], 'page' => 2])->assertRedirect(route('admin.media.index'));
        $this->actingAs($this->admin)->get(route('admin.media.index'))->assertOk()
            ->assertSee(__('cms.media.select_page'))->assertSee('form="delete-selected"', false);
    }
}
