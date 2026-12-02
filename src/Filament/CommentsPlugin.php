<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Ruvelo\Comments\Filament\Resources\CommentResource;

/**
 * Adds the comment moderation queue to a Filament (4 or 5) panel:
 *
 *     $panel->plugin(\Ruvelo\Comments\Filament\CommentsPlugin::make());
 *
 * Only for apps that have filament/filament installed; nothing here loads
 * unless you register the plugin. Access follows the comments-moderate
 * gate.
 */
class CommentsPlugin implements Plugin
{
    protected ?string $navigationGroup = null;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'ruvelo-comments';
    }

    /**
     * Put "Comments" under a navigation group.
     */
    public function navigationGroup(?string $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): ?string
    {
        return $this->navigationGroup;
    }

    public function register(Panel $panel): void
    {
        $panel->resources([CommentResource::class]);
    }

    public function boot(Panel $panel): void {}
}
