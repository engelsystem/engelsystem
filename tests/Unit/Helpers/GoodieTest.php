<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Helpers;

use Engelsystem\Config\Config;
use Engelsystem\Config\GoodieType;
use Engelsystem\Helpers\Goodie;
use Engelsystem\Models\User\User;
use Engelsystem\Models\Worklog;
use Engelsystem\Test\Unit\HasDatabase;
use Engelsystem\Test\Unit\TestCase;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use PDO;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversMethod(Goodie::class, 'type')]
#[CoversMethod(Goodie::class, 'isMailConsentEnabled')]
#[CoversMethod(Goodie::class, 'shiftScoreQuery')]
#[CoversMethod(Goodie::class, 'userScore')]
#[CoversMethod(Goodie::class, 'worklogScoreQuery')]
class GoodieTest extends TestCase
{
    use HasDatabase;

    public static function types(): array
    {
        return [
            ['none', GoodieType::None],
            ['goodie', GoodieType::Goodie],
            ['tshirt', GoodieType::Tshirt],
        ];
    }

    #[DataProvider('types')]
    public function testType(?string $type, GoodieType $expected): void
    {
        $config = $this->app->get('config');
        $config->set('goodie_type', $type);
        $result = Goodie::type();

        $this->assertEquals($expected, $result);
    }

    public function testIsMailConsentEnabled(): void
    {
        $config = $this->app->get('config');
        $config->set('goodie_type', 'goodie');
        $config->set('enable_email_goodie', false);

        $this->assertFalse(Goodie::isMailConsentEnabled());

        $config->set('enable_email_goodie', true);
        $this->assertTrue(Goodie::isMailConsentEnabled());
    }

    public function testShiftScoreQuery(): void
    {
        $result = Goodie::shiftScoreQuery();

        $this->assertEquals('0', $result->getValue(new SQLiteGrammar(new Connection(new PDO('sqlite::memory:')))));
    }

    public function testUserScore(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        Worklog::factory()->create(['user_id' => $user->id, 'hours' => 42.23]);

        $result = Goodie::userScore($user);

        $this->assertEquals(42.23, $result);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->initDatabase();
        $this->app->instance('config', new Config(['night_shifts' => ['enabled' => false]]));
    }
}
