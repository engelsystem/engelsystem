<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Events\Listener;

use Engelsystem\Config\Config;
use Engelsystem\Events\DataEvent;
use Engelsystem\Events\Listener\News;
use Engelsystem\Events\NewsEvent;
use Engelsystem\Mail\EngelsystemMailer;
use Engelsystem\Models\News as NewsModel;
use Engelsystem\Models\NewsComment;
use Engelsystem\Models\User\Settings;
use Engelsystem\Models\User\User;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\Test\TestLogger;

#[CoversMethod(News::class, 'created')]
#[CoversMethod(News::class, '__construct')]
#[CoversMethod(News::class, 'sendMail')]
#[CoversMethod(News::class, 'updated')]
#[CoversMethod(News::class, 'commentCreated')]
class NewsTest extends TestCase
{
    use HasDatabase;

    protected TestLogger $log;

    protected EngelsystemMailer | MockObject $mailer;

    protected NewsModel $news;

    protected User $user;

    public function testCreated(): void
    {
        $this->mailer->expects($this->once())
            ->method('sendViewTranslated')
            ->willReturnCallback(function (User $user, string $subject, string $template, array $data): bool {
                $this->assertEquals($this->user->id, $user->id);
                $this->assertEquals('notification.news.new', $subject);
                $this->assertEquals('emails/news-new', $template);
                $this->assertEquals('Foo', array_values($data)[0]);

                return true;
            });

        /** @var News $listener */
        $listener = $this->app->make(News::class);
        $listener->created(new NewsEvent('news.created', $this->news));
    }

    public function testCreatedNoNotification(): void
    {
        $this->setExpects($this->mailer, 'sendViewTranslated', null, null, $this->never());

        /** @var News $listener */
        $listener = $this->app->make(News::class);
        $listener->created(new NewsEvent('news.created', $this->news, false));
    }

    public function testUpdated(): void
    {
        $this->mailer->expects($this->once())
            ->method('sendViewTranslated')
            ->willReturnCallback(function (User $user, string $subject, string $template, array $data): bool {
                $this->assertEquals($this->user->id, $user->id);
                $this->assertEquals('notification.news.updated', $subject);
                $this->assertEquals('emails/news-updated', $template);
                $this->assertEquals('Foo', array_values($data)[0]);

                return true;
            });

        /** @var News $listener */
        $listener = $this->app->make(News::class);
        $listener->updated(new NewsEvent('news.updated', $this->news));
    }

    public function testUpdatedNoNotification(): void
    {
        $this->setExpects($this->mailer, 'sendViewTranslated', null, null, $this->never());

        /** @var News $listener */
        $listener = $this->app->make(News::class);
        $listener->updated(new NewsEvent('news.updated', $this->news, false));
    }

    public function testCommentCreated(): void
    {
        // Create a news author with email_news enabled
        $author = User::factory()
            ->has(Settings::factory(['email_news' => true]))
            ->create();

        $news = NewsModel::factory(['user_id' => $author->id])->create();

        // Create a comment by a different user
        $commenter = User::factory()->create();
        $comment = NewsComment::factory([
            'news_id' => $news->id,
            'user_id' => $commenter->id,
            'text' => 'Test comment',
        ])->create();

        $this->mailer->expects($this->once())
            ->method('sendViewTranslated')
            ->willReturnCallback(function (
                User $recipient,
                string $subject,
                string $template,
                array $data
            ) use (
                $author,
                $news,
                $comment
            ): bool {
                $this->assertEquals($author->id, $recipient->id);
                $this->assertEquals('notification.news.comment.new', $subject);
                $this->assertEquals('emails/news-comment-new', $template);
                $this->assertEquals($news->id, $data['news']->id);
                $this->assertEquals($comment->id, $data['comment']->id);
                return true;
            });

        /** @var News $listener */
        $listener = $this->app->make(News::class);
        $listener->commentCreated(new DataEvent('news.comment.created', ['comment' => $comment]));
    }

    public function testCommentCreatedOwnComment(): void
    {
        // Author comments on their own news - should not notify
        $author = User::factory()
            ->has(Settings::factory(['email_news' => true]))
            ->create();

        $news = NewsModel::factory(['user_id' => $author->id])->create();
        $comment = NewsComment::factory([
            'news_id' => $news->id,
            'user_id' => $author->id,
        ])->create();

        $this->mailer->expects($this->never())->method('sendViewTranslated');

        /** @var News $listener */
        $listener = $this->app->make(News::class);
        $listener->commentCreated(new DataEvent('news.comment.created', ['comment' => $comment]));
    }

    public function testCommentCreatedEmailDisabled(): void
    {
        // Author has email_news disabled - should not notify
        $author = User::factory()
            ->has(Settings::factory(['email_news' => false]))
            ->create();

        $news = NewsModel::factory(['user_id' => $author->id])->create();
        $commenter = User::factory()->create();
        $comment = NewsComment::factory([
            'news_id' => $news->id,
            'user_id' => $commenter->id,
        ])->create();

        $this->mailer->expects($this->never())->method('sendViewTranslated');

        /** @var News $listener */
        $listener = $this->app->make(News::class);
        $listener->commentCreated(new DataEvent('news.comment.created', ['comment' => $comment]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();

        $this->log = new TestLogger();
        $this->app->instance(LoggerInterface::class, $this->log);

        $this->mailer = $this->createMock(EngelsystemMailer::class);
        $this->app->instance(EngelsystemMailer::class, $this->mailer);

        $this->app->instance('config', new Config());

        $this->news = NewsModel::factory(['title' => 'Foo'])->create();

        $this->user = User::factory()
            ->has(Settings::factory([
                'language' => '',
                'theme' => 1,
                'email_news' => true,
            ]))
            ->create();
    }
}
