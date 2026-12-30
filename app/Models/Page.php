<?php

namespace App\Models;

use App\Models\Concerns\GoesToTrash;
use App\Models\Concerns\HasEditVersion;
use App\Support\Cms;
use App\Support\Security\SecurityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class Page extends Model
{
    use GoesToTrash, HasEditVersion;

    public const REVISION_TYPE = Revision::TYPE_PAGE;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'title',
        'slug',
        'body',
        'sections_json',
        'featured_image',
        'status',
        'show_in_nav',
        'is_home',
        'hide_header',
        'hide_footer',
        'nav_order',
        'meta_title',
        'meta_description',
        'author_id',
    ];

    protected function casts(): array
    {
        return [
            'show_in_nav' => 'boolean',
            'is_home' => 'boolean',
            'hide_header' => 'boolean',
            'hide_footer' => 'boolean',
            'nav_order' => 'integer',
        ];
    }

    /** The site's home page. Older sites can have more than one by accident: visitors get the first. */
    public static function home(): ?self
    {
        return self::query()->where('is_home', true)->orderBy('id')->first();
    }

    /** False for an extra home page, which visitors never see and which can be deleted. */
    public function isTheHome(): bool
    {
        return $this->is_home && self::home()?->id === $this->id;
    }

    /** An extra home page comes back as an ordinary page. */
    protected function hiddenValues(): array
    {
        return ['status' => self::STATUS_DRAFT, 'is_home' => false];
    }

    protected function onlyTrashable(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('is_home', false)
            ->orWhere('id', '!=', fn ($home) => $home->selectRaw('min(id)')->from('pages')->where('is_home', true)));
    }

    /**
     * The home page, made from $attributes when there is none. Checked and added in one statement, so
     * opening the builder twice at the same moment makes one page.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function homeOrCreate(array $attributes): self
    {
        $page = (new self)->forceFill($attributes + ['created_at' => now(), 'updated_at' => now()]);
        $page->is_home = true;
        $values = $page->getAttributes();
        $row = DB::query()->fromRaw('(select 1 as one) as one_row')
            ->selectRaw(implode(', ', array_fill(0, count($values), '?')), array_values($values))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('pages')->where('is_home', true));
        // Two at once can deadlock on MySQL, which stops one of them: it tries again and finds the page.
        DB::transaction(fn () => DB::table('pages')->insertUsing(array_keys($values), $row), 3);

        return self::home() ?? throw new RuntimeException('The home page could not be created.');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeInNav(Builder $query): Builder
    {
        $query->published()->where('show_in_nav', true);

        if (Schema::hasColumn('pages', 'is_home')) {
            $query->where('is_home', false);
        }

        return $query
            ->orderBy('nav_order')
            ->orderBy('title');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sections(): array
    {
        if (! is_string($this->sections_json) || trim($this->sections_json) === '') {
            return [];
        }

        $decoded = json_decode($this->sections_json, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    public function hasSections(): bool
    {
        return count($this->sections()) > 0;
    }

    public function publicUrl(): string
    {
        if ($this->is_home) {
            return route('home');
        }

        return route('pages.show', $this->slug);
    }

    public function featuredImageUrl(): ?string
    {
        // A deleted file shows as a broken image, so the page goes without one instead
        if (! $this->featured_image || Cms::uploadIsMissing($this->featured_image)) {
            return null;
        }

        return Cms::resolvePublicUrl($this->featured_image);
    }

    /** Admin-path words that only clash with longer addresses (/order/…, /go/…, /sitemap.xml), never with a page. */
    private const FREE_FOR_PAGES = ['order', 'sitemap', 'robots', 'go', 'api', 'cms-forms', 'cms-shop'];

    /**
     * Addresses a page can never use: the system's own folders and routes, the blog and the admin
     * panel own them, so a page there could never be opened. $keep is the page's current address,
     * which it may always keep.
     *
     * @return list<string>
     */
    public static function reservedSlugs(?string $keep = null): array
    {
        $reserved = array_merge(
            (array) config('cms.reserved_slugs', []),
            array_diff(SecurityService::RESERVED_PREFIXES, self::FREE_FOR_PAGES),
            [Cms::blogSlug(), SecurityService::resolveAdminPrefix()],
        );

        return array_values(array_diff(array_unique($reserved), $keep !== null ? [$keep] : []));
    }

    public static function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'page';
        $reserved = static::reservedSlugs($ignoreId ? static::query()->whereKey($ignoreId)->value('slug') : null);
        $slug = in_array($base, $reserved, true) ? $base.'-page' : $base;
        $counter = 2;

        while (
            in_array($slug, $reserved, true) ||
            static::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    /** Everything a saved version of this page holds, its builder sections included. */
    public function revisionPayload(): array
    {
        return [
            'title' => $this->title,
            'slug' => $this->slug,
            'body' => $this->body,
            'sections_json' => $this->sections_json,
            'featured_image' => $this->featured_image,
            'status' => $this->status,
            'show_in_nav' => $this->show_in_nav,
            'nav_order' => $this->nav_order,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'hide_header' => $this->hide_header,
            'hide_footer' => $this->hide_footer,
        ];
    }
}
