<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Filament\Resources\CommentResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Ruvelo\Comments\Filament\Resources\CommentResource;
use Ruvelo\Comments\Models\Comment;

class ListComments extends ListRecords
{
    protected static string $resource = CommentResource::class;

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'pending' => Tab::make(__('comments::comments.status.pending'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull($query->qualifyColumn('deleted_at'))->scopes('pending'))
                ->badge(fn (): int => Comment::query()->pending()->count()),
            'spam' => Tab::make(__('comments::comments.status.spam'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull($query->qualifyColumn('deleted_at'))->scopes('spam'))
                ->badge(fn (): int => Comment::query()->spam()->count()),
            'approved' => Tab::make(__('comments::comments.status.approved'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull($query->qualifyColumn('deleted_at'))->scopes('approved')),
            'deleted' => Tab::make(__('comments::comments.status.deleted'))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull($query->qualifyColumn('deleted_at'))),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'pending';
    }
}
