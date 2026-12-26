<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Filament\Resources;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\Filament\CommentsPlugin;
use Ruvelo\Comments\Filament\Resources\CommentResource\Pages\ListComments;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Support\Commentables;

/**
 * The moderation queue as a Filament resource: Waiting, Spam, Approved and
 * Deleted tabs, with approve, spam and reject on each comment and in bulk.
 * Registered by CommentsPlugin. Only people who pass comments-moderate
 * see it.
 */
class CommentResource extends Resource
{
    protected static ?string $model = Comment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $modelLabel = 'comment';

    public static function getNavigationLabel(): string
    {
        return __('comments::comments.filament.navigation');
    }

    protected static ?string $slug = 'comments';

    public static function canAccess(): bool
    {
        return self::moderator();
    }

    public static function canViewAny(): bool
    {
        return self::moderator();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return self::moderator();
    }

    public static function getNavigationGroup(): ?string
    {
        $panel = Filament::getCurrentPanel();
        $plugin = $panel?->hasPlugin('ruvelo-comments') ? $panel->getPlugin('ruvelo-comments') : null;

        return $plugin instanceof CommentsPlugin ? $plugin->getNavigationGroup() : null;
    }

    /**
     * How many comments wait for a decision: pending plus spam.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = Comment::query()->whereNull('approved_at')->count();

        return $count > 0 ? (string) $count : null;
    }

    /**
     * @return Builder<Comment>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Comment> $query */
        $query = parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);

        return $query->with(['author', 'commentable']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('author_type')
                    ->label(__('comments::comments.filament.author'))
                    ->state(fn (Comment $record): string => $record->authorName()),
                TextColumn::make('body')
                    ->label(__('comments::comments.filament.comment'))
                    ->state(fn (Comment $record): string => $record->trashed() ? __('comments::comments.filament.deleted_excerpt', ['excerpt' => $record->excerpt(120)]) : $record->excerpt(120))
                    ->wrap()
                    ->searchable(),
                TextColumn::make('commentable_type')
                    ->label(__('comments::comments.filament.on'))
                    ->state(function (Comment $record): string {
                        $title = Commentables::call($record->commentable, 'commentTitle');

                        return is_string($title) ? $title : class_basename($record->commentable_type).' #'.$record->commentable_id;
                    })
                    ->url(fn (Comment $record): ?string => Comments::url($record), shouldOpenInNewTab: true),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (Comment $record): string => $record->trashed() ? 'deleted' : $record->moderationStatus())
                    ->color(fn (string $state): string => match ($state) {
                        Comment::APPROVED => 'success',
                        Comment::SPAM => 'danger',
                        'deleted' => 'gray',
                        default => 'warning',
                    })
                    ->description(fn (Comment $record): ?string => $record->isSpam() ? $record->status_reason : null),
                TextColumn::make('created_at')
                    ->label(__('comments::comments.filament.posted'))
                    ->since()
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(fn (Comment $record): string => $record->isSpam() ? __('comments::comments.filament.not_spam') : __('comments::comments.filament.approve'))
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (Comment $record): bool => $record->isHeld() && ! $record->trashed())
                    ->action(fn (Comment $record) => Comments::approve($record)),
                Action::make('spam')
                    ->label(__('comments::comments.filament.spam'))
                    ->icon('heroicon-o-shield-exclamation')
                    ->color('gray')
                    ->visible(fn (Comment $record): bool => ! $record->isSpam() && ! $record->trashed())
                    ->action(fn (Comment $record) => Comments::markAsSpam($record, self::user())),
                Action::make('reject')
                    ->label(fn (Comment $record): string => $record->isHeld() ? __('comments::comments.filament.reject') : __('comments::comments.filament.delete'))
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Comment $record): bool => ! $record->trashed())
                    ->action(fn (Comment $record) => Comments::reject($record, self::user())),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                        ->label(__('comments::comments.filament.approve'))
                        ->icon('heroicon-o-check')
                        ->action(fn (Collection $records) => self::each($records, function (Comment $comment): void {
                            if (! $comment->trashed()) {
                                Comments::approve($comment);
                            }
                        }))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('spam')
                        ->label(__('comments::comments.filament.mark_spam'))
                        ->icon('heroicon-o-shield-exclamation')
                        ->action(fn (Collection $records) => self::each($records, fn (Comment $comment) => Comments::markAsSpam($comment, self::user())))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('reject')
                        ->label(__('comments::comments.filament.reject'))
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => self::each($records, fn (Comment $comment) => Comments::reject($comment, self::user())))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListComments::route('/'),
        ];
    }

    /**
     * @param  Collection<array-key, Model>  $records
     * @param  \Closure(Comment): mixed  $action
     */
    private static function each(Collection $records, \Closure $action): void
    {
        foreach ($records as $record) {
            if ($record instanceof Comment) {
                $action($record);
            }
        }
    }

    private static function moderator(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof Authenticatable && Comments::canModerate($user);
    }

    private static function user(): ?Model
    {
        $user = Filament::auth()->user();

        return $user instanceof Model ? $user : null;
    }
}
