<?php

declare(strict_types=1);

namespace Ruvelo\Comments\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase as Orchestra;
use Ruvelo\Comments\Comments;
use Ruvelo\Comments\CommentsServiceProvider;
use Ruvelo\Comments\Markdown\Renderer;
use Ruvelo\Comments\Models\Comment;
use Ruvelo\Comments\Notifications\Notifier;
use Ruvelo\Comments\Tests\Fixtures\Post;
use Ruvelo\Comments\Tests\Fixtures\User;
use Ruvelo\Inbox\InboxServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [CommentsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('c', 32)));
        $app['config']->set('app.url', 'https://app.test');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::database());
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('comments.commentables', ['post' => Post::class]);
    }

    /**
     * SQLite in memory, or the MySQL, MariaDB or PostgreSQL that
     * DB_CONNECTION names (CI runs the suite on each).
     *
     * @return array<string, mixed>
     */
    private static function database(): array
    {
        $driver = getenv('DB_CONNECTION') ?: 'sqlite';
        $driver = $driver === 'testing' ? 'sqlite' : $driver;

        if ($driver === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        }

        return [
            'driver' => $driver,
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'port' => getenv('DB_PORT') ?: ($driver === 'pgsql' ? '5432' : '3306'),
            'database' => getenv('DB_DATABASE') ?: 'comments_test',
            'username' => getenv('DB_USERNAME') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
            'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
            'collation' => $driver === 'pgsql' ? null : 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];
    }

    /**
     * The app's tables (users, posts, notifications) are a fixture
     * migration, so RefreshDatabase builds them with the package's.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->app->afterResolving('migrator', function ($migrator): void {
            $migrator->path(__DIR__.'/Fixtures/migrations');

            // laravel-inbox's tables too, so its integration tests find them
            // on databases that are migrated once for the whole suite.
            if (class_exists(InboxServiceProvider::class)) {
                $migrator->path(dirname((string) (new \ReflectionClass(InboxServiceProvider::class))->getFileName(), 2).'/database/migrations');
            }
        });

        // The page the thread lives on, for redirects back.
        Route::middleware('web')->get('/posts/{post}', fn (Post $post) => view('thread-page', ['post' => $post]));
    }

    protected function setUp(): void
    {
        parent::setUp();

        app('view')->addLocation(__DIR__.'/Fixtures/views');
        app(Renderer::class)->reset();
        Notifier::$filter = null;
    }

    protected function user(string $name = 'Ada Lovelace', array $attributes = []): User
    {
        $first = strtolower(explode(' ', $name)[0]);

        return User::forceCreate([
            'name' => $name,
            'username' => $first,
            'email' => $first.'@example.com',
            'password' => 'secret',
            ...$attributes,
        ]);
    }

    protected function newPost(?User $owner = null, array $attributes = []): Post
    {
        return Post::forceCreate(['title' => 'Release notes', 'user_id' => $owner?->id, ...$attributes]);
    }

    protected function comment(Post $post, User $author, string $body = 'Hello', ?Comment $parent = null): Comment
    {
        return Comments::post($post, $author, $body, $parent);
    }

    protected function moderators(string ...$names): void
    {
        Gate::define('comments-moderate', fn (User $user) => in_array($user->name, $names, true));
    }
}
