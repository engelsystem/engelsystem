<?php

declare(strict_types=1);

namespace Engelsystem\Test\Unit\Models;

use Engelsystem\Models\Faq;
use Engelsystem\Models\Shifts\Shift;
use Engelsystem\Models\Shifts\ShiftType;
use Engelsystem\Models\Tag;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(Tag::class, '__construct')]
#[CoversMethod(Tag::class, 'faqs')]
#[CoversMethod(Tag::class, 'shifts')]
#[CoversMethod(Tag::class, 'shiftTypes')]
class TagTest extends ModelTestCase
{
    public function testFaqs(): void
    {
        /** @var Faq $faq1 */
        $faq1 = Faq::factory()->create();
        /** @var Faq $faq2 */
        $faq2 = Faq::factory()->create();

        $model = new Tag();
        $model->name = 'Some Tag';
        $model->save();

        $model->faqs()->attach($faq1);
        $model->faqs()->attach($faq2);

        /** @var Tag $savedModel */
        $savedModel = Tag::all()->last();
        $this->assertEquals($faq1->question, $savedModel->faqs[0]->question);
        $this->assertEquals($faq2->question, $savedModel->faqs[1]->question);
    }

    public function testShifts(): void
    {
        /** @var Shift $shift1 */
        $shift1 = Shift::factory()->create();
        /** @var Shift $shift2 */
        $shift2 = Shift::factory()->create();

        $model = new Tag();
        $model->name = 'Some Tag';
        $model->save();

        $model->shifts()->attach($shift1);
        $model->shifts()->attach($shift2);

        /** @var Tag $savedModel */
        $savedModel = Tag::all()->last();
        $this->assertEquals($shift1->title, $savedModel->shifts[0]->title);
        $this->assertEquals($shift2->title, $savedModel->shifts[1]->title);
    }

    public function testShiftTypes(): void
    {
        /** @var ShiftType $type1 */
        $type1 = ShiftType::factory()->create();
        /** @var ShiftType $type2 */
        $type2 = ShiftType::factory()->create();

        $model = new Tag();
        $model->name = 'Some Tag';
        $model->save();

        $model->shiftTypes()->attach($type1);
        $model->shiftTypes()->attach($type2);

        /** @var Tag $savedModel */
        $savedModel = Tag::all()->last();
        $this->assertEquals($type1->name, $savedModel->shiftTypes[0]->name);
        $this->assertEquals($type2->name, $savedModel->shiftTypes[1]->name);
    }
}
