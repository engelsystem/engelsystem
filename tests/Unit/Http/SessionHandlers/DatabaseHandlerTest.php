<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Http\SessionHandlers;

use Engelsystem\Helpers\Authenticator;
use Engelsystem\Helpers\Carbon;
use Engelsystem\Http\SessionHandlers\DatabaseHandler;
use Engelsystem\Models\Session;
use Engelsystem\Models\User\User;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use Exception;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(DatabaseHandler::class, '__construct')]
#[CoversMethod(DatabaseHandler::class, 'read')]
#[CoversMethod(DatabaseHandler::class, 'write')]
#[CoversMethod(DatabaseHandler::class, 'destroy')]
#[CoversMethod(DatabaseHandler::class, 'gc')]
class DatabaseHandlerTest extends TestCase
{
    use HasDatabase;

    public function testRead(): void
    {
        $handler = new DatabaseHandler($this->database, 30, 30);
        $this->assertEquals('', $handler->read('foo'));

        $this->database->getConnection()
            ->table('sessions')
            ->insert([
                ['id' => 'id-foo', 'payload' => 'Lorem Ipsum', 'last_activity' => Carbon::now()],
            ]);
        $this->assertEquals('Lorem Ipsum', $handler->read('id-foo'));
    }

    public function testWrite(): void
    {
        $user = User::factory()->create();
        $auth = $this->createMock(Authenticator::class);
        $auth->expects($this->exactly(2))
            ->method('user')
            ->willReturnOnConsecutiveCalls(null, $user);
        $this->app->instance('authenticator', $auth);

        $handler = new DatabaseHandler($this->database, 30, 30);

        $userExists = false;
        foreach (['Lorem Ipsum', 'Dolor Sit!'] as $data) {
            $this->assertTrue($handler->write('id-foo', $data));

            $return = Session::whereId('id-foo')->get();
            $this->assertCount(1, $return);

            /** @var Session $session */
            $session = $return->first();
            $this->assertEquals($data, $session->payload);

            if ($userExists) {
                $this->assertNotNull($session->user);
                $this->assertEquals($user->id, $session->user->id);
            } else {
                $this->assertNull($session->user);
            }

            $userExists = true;
        }
    }

    public function testWriteIgnoreUserErrors(): void
    {
        $auth = $this->createMock(Authenticator::class);
        $auth->expects($this->once())
            ->method('user')
            ->willReturnCallback(function (): void {
                throw new Exception();
            });
        $this->app->instance('authenticator', $auth);

        $handler = new DatabaseHandler($this->database, 30, 30);

        $handler->write('id-foo', 'test');

        /** @var Session $session */
        $session = Session::whereId('id-foo')->first();
        $this->assertNull($session->user_id);
    }

    public function testDestroy(): void
    {
        $table = $this->database->getConnection()->table('sessions');
        $table
            ->insert([
                ['id' => 'id-foo', 'payload' => 'Lorem Ipsum', 'last_activity' => Carbon::now()->subHours(25)],
                ['id' => 'id-bar', 'payload' => 'Dolor Sit', 'last_activity' => Carbon::now()],
            ]);

        $handler = new DatabaseHandler($this->database, 30, 30);
        $this->assertTrue($handler->destroy('id-baz'));

        $return = $table->get();
        $this->assertCount(2, $return);

        $this->assertTrue($handler->destroy('id-bar'));

        $return = $table->get();
        $this->assertCount(1, $return);

        $return = $return->first();
        $this->assertEquals('id-foo', $return->id);
    }

    public function testGc(): void
    {
        User::factory()->create(['id' => 42]);
        $now = Carbon::now();
        $table = $this->database->getConnection()->table('sessions');
        $table
            ->insert([
                ['id' => 'id-foo', 'payload' => '', 'user_id' => null, 'last_activity' => $now->copy()->subHours(49)],
                ['id' => '42', 'payload' => '', 'user_id' => 42, 'last_activity' => $now->copy()->subSeconds(60 * 60)],
                ['id' => '23', 'payload' => '', 'user_id' => null, 'last_activity' => $now->copy()->subHours(24)],
                ['id' => 'id-bar', 'payload' => 'Dolor Sit', 'user_id' => null, 'last_activity' => $now->copy()],
                ['id' => 'test', 'payload' => 'nothing', 'user_id' => 42, 'last_activity' => $now->copy()->subDays(42)],
            ]);

        $handler = new DatabaseHandler($this->database, 2 * 24 * 60 * 60, 60 * 30);

        // Max lifetime gets overwritten by settings anyway
        $this->assertEquals(3, $handler->gc(42));

        $return = $table->get();
        $this->assertCount(2, $return);

        $return = $return->last();
        $this->assertEquals('id-bar', $return->id);
    }

    /**
     * Prepare tests
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->initDatabase();
    }
}
