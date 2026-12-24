<?php

declare(strict_types=1);

namespace Tests\Unit\Util;

use Codeception\Step\Action;
use Codeception\Util\ActionSequence;
use Codeception\Util\Fixtures;
use Codeception\Util\Maybe;
use Tests\Support\UnitTestCase;

final class MaybeTest extends UnitTestCase
{
    public function testAnswersToAnything(): void
    {
        $maybe = new Maybe();
        self::assertSame(['?', 0, []], [(string) $maybe->user->name()['first'], count($maybe), iterator_to_array($maybe)]);
        self::assertFalse(isset($maybe['key']));
        $maybe->name = 'ignored';
        self::assertSame('?', (string) $maybe);
    }

    public function testWrapsValues(): void
    {
        $list = new Maybe(['a' => 1]);
        $list['b'] = 2;
        $list[] = 3;
        unset($list['a']);
        self::assertSame([2, 2, '{"b":2,"0":3}'], [$list['b']->value(), count($list), json_encode($list)]);
        self::assertSame(['b' => 2, 0 => 3], iterator_to_array($list));
        self::assertEquals($list, unserialize(serialize($list)));

        $object = new Maybe((object) ['color' => 'blue']);
        $object->color = 'red';
        self::assertSame('red', $object->color->value());
        $nested = new Maybe(['a' => ['b' => 1], 'c' => 5]);
        $nested->d = 2;
        self::assertSame([1, null, 2], [$nested->a->b->value(), $nested['c']['x']['y']->value(), $nested->d->value()]);
        self::assertInstanceOf(Maybe::class, $object->missing());
        $list = new Maybe(new \ArrayObject(['x']));
        self::assertSame([1, ['x']], [$list->count(), iterator_to_array($list)]);
        self::assertSame(['5', '["x"]', 5, null], [(string) new Maybe(5), (string) new Maybe(['x']), new Maybe(5)->value(), new Maybe()->value()]);
    }

    public function testKeepsFixtures(): void
    {
        Fixtures::add('a', ['x']);
        Fixtures::add('b', 'y');
        self::assertSame([['x'], true], [Fixtures::get('a'), Fixtures::exists('b')]);
        Fixtures::cleanup('b');
        self::assertSame([true, false], [Fixtures::exists('a'), Fixtures::exists('b')]);
        Fixtures::cleanup();
        $this->expectExceptionMessage('a not found in fixtures');
        Fixtures::get('a');
    }

    public function testRecordsActions(): void
    {
        $sequence = ActionSequence::build()->click('OK')->see('Done', '#title')
            ->fromArray(['click' => 'Next', 'fill' => ['name', 'x']])
            ->fromArray([['click' => 'A'], ['click' => 'B']]);
        self::assertSame("click: 'OK', see: 'Done','#title', click: 'Next', fill: 'name','x', click: 'A', click: 'B'", (string) $sequence);
        self::assertContainsOnlyInstancesOf(Action::class, $sequence->getActions());
    }

    public function testPerformsActions(): void
    {
        $context = new \ArrayObject();
        ActionSequence::build()->append('a')->append('b')->run($context);
        self::assertSame(['a', 'b'], $context->getArrayCopy());
        $this->expectExceptionMessage('at seek 9');
        ActionSequence::build()->seek(9)->run(new \ArrayIterator([]));
    }

    public function testSequencesMayBeExtended(): void
    {
        $sequence = new class ('OK') extends ActionSequence {
            public function __construct(string $button)
            {
                $this->click($button);
            }
        };
        self::assertSame(["click: 'OK'", ''], [(string) $sequence, (string) $sequence::build()]);
    }
}
