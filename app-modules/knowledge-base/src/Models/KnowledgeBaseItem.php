<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace AidingApp\KnowledgeBase\Models;

use AidingApp\Ai\Models\Contracts\AiFile;
use AidingApp\Audit\Models\Concerns\Auditable as AuditableTrait;
use AidingApp\KnowledgeBase\Database\Factories\KnowledgeBaseItemFactory;
use AidingApp\KnowledgeBase\Enums\ConcernStatus;
use AidingApp\KnowledgeBase\Observers\KnowledgeBaseItemObserver;
use AidingApp\Portal\Models\KnowledgeBaseArticleVote;
use App\Models\Concerns\InteractsWithTags;
use App\Models\Contracts\HasTags;
use App\Models\Media;
use App\Models\User;
use CanyonGBS\Common\Filament\Forms\RichContentPlugins\VideoRichContentPlugin;
use Filament\Forms\Components\RichEditor\FileAttachmentProviders\SpatieMediaLibraryFileAttachmentProvider;
use Filament\Forms\Components\RichEditor\Models\Concerns\InteractsWithRichContent;
use Filament\Forms\Components\RichEditor\Models\Contracts\HasRichContent;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids as HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @mixin IdeHelperKnowledgeBaseItem
 */
#[ObservedBy([KnowledgeBaseItemObserver::class])]
class KnowledgeBaseItem extends Model implements AiFile, Auditable, HasMedia, HasRichContent, HasTags
{
    use UsesTenantConnection;
    use AuditableTrait;
    use HasUuids;

    /** @use InteractsWithMedia<Media> */
    use InteractsWithMedia;

    use InteractsWithRichContent;
    use SoftDeletes;
    use InteractsWithTags;

    /** @use HasFactory<KnowledgeBaseItemFactory> */
    use HasFactory;

    protected $table = 'knowledge_base_articles';

    protected $casts = [
        'is_featured' => 'boolean',
        'public' => 'boolean',
        'article_details' => 'array',
        'has_table_of_contents' => 'boolean',
        'are_broken_links_detected' => 'boolean',
        'broken_links' => 'array',
        'are_broken_images_detected' => 'boolean',
        'broken_images' => 'array',
        'expires_at' => 'datetime',
    ];

    protected $fillable = [
        'article_details',
        'category_id',
        // TODO: Cleanup Task (knowledge-base-item-notes): Remove 'notes' once the notes column has been dropped.
        'notes',
        'public',
        'status_id',
        'title',
        'is_featured',
        'has_table_of_contents',
        'are_broken_links_detected',
        'broken_links',
        'are_broken_images_detected',
        'broken_images',
        'expires_at',
    ];

    /**
     * @return BelongsTo<KnowledgeBaseStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseStatus::class);
    }

    /**
     * @return BelongsTo<KnowledgeBaseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(KnowledgeBaseCategory::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('article_details');

        $this->addMediaCollection('article_attachments');
    }

    public function setUpRichContent(): void
    {
        $this->registerRichContent('article_details')
            ->fileAttachmentProvider(
                SpatieMediaLibraryFileAttachmentProvider::make()
                    ->collection('article_details')
            )
            ->plugins([
                VideoRichContentPlugin::make(),
            ]);
    }

    /**
     * @param Builder<KnowledgeBaseItem> $query
     *
     * @return Builder<KnowledgeBaseItem>
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('public', true);
    }

    /**
     * @return HasMany<KnowledgeBaseArticleVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(KnowledgeBaseArticleVote::class, 'article_id');
    }

    /**
     * @return HasMany<KnowledgeBaseItemConcern, $this>
     */
    public function concerns(): HasMany
    {
        return $this->hasMany(KnowledgeBaseItemConcern::class);
    }

    /**
     * @return HasMany<KnowledgeBaseItemNote, $this>
     */
    public function itemNotes(): HasMany
    {
        return $this->hasMany(KnowledgeBaseItemNote::class);
    }

    /**
     * @return BelongsToMany<User, $this, ManagerKnowledgeBaseItem>
     */
    public function managers(): BelongsToMany
    {
        return $this
            ->belongsToMany(User::class, 'manager_knowledge_base_items', 'knowledge_base_item_id', 'manager_id')
            ->using(ManagerKnowledgeBaseItem::class)
            ->withTimestamps();
    }

    public function getKey(): string
    {
        return parent::getKey();
    }

    public function getName(): ?string
    {
        return $this->title;
    }

    public function getParsingResults(): ?string
    {
        return $this->article_details_fulltext;
    }

    /**
     * @return Attribute<string, never>
     */
    protected function titleFilled(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes): bool => ! empty($attributes['title']),
        );
    }

    /**
     * @return Attribute<string, never>
     */
    protected function articleFilled(): Attribute
    {
        return Attribute::make(
            get: function (): bool {
                if (blank($this->article_details)) {
                    return false;
                }

                if (($this->article_details['type'] ?? null) === 'doc'
                    && collect((array) ($this->article_details['content'] ?? []))
                        ->every(fn (array $node): bool => empty($node['content'] ?? []) || $node['content'] === [['type' => 'text', 'text' => '']])
                ) {
                    return false;
                }

                return true;
            },
        );
    }

    /**
     * @return Attribute<string, never>
     */
    protected function managerAssigned(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->managers->isNotEmpty(),
        );
    }

    /**
     * @return Attribute<string, never>
     */
    protected function noUnresolvedConcerns(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->concerns
                ->where('status', '!=', ConcernStatus::Resolved)
                ->where('status', '!=', ConcernStatus::Archived)
                ->isEmpty(),
        );
    }

    /**
     * @return Attribute<string, never>
     */
    protected function noBrokenLinks(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ! $this->are_broken_links_detected,
        );
    }

    /**
     * @return Attribute<string, never>
     */
    protected function noBrokenImages(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => ! $this->are_broken_images_detected,
        );
    }

    /**
     * @return Attribute<string, never>
     */
    protected function health(): Attribute
    {
        return Attribute::make(
            get: function (): bool {
                return $this->title_filled
                    && $this->article_filled
                    && $this->manager_assigned
                    && $this->no_unresolved_concerns
                    && $this->no_broken_links
                    && $this->no_broken_images;
            },
        );
    }
}
