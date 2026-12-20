<?php

namespace Tests\Unit;

use App\Domain\Orders\FinalOrder;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FinalOrderTest extends TestCase
{
    public function test_pending_addition_does_not_change_the_kitchen_reference(): void
    {
        $order = new FinalOrder(portions: 10);
        $order->requestAddition(2);

        $this->assertSame(10, $order->portions());
        $this->assertSame(1, $order->version());
        $this->assertSame(2, $order->pendingAddition());
    }

    public function test_approval_updates_the_reference_once(): void
    {
        $order = new FinalOrder(portions: 10);
        $order->requestAddition(2);
        $order->approveAddition();

        $this->assertSame(12, $order->portions());
        $this->assertSame(2, $order->version());
        $this->assertNull($order->pendingAddition());
        $this->expectException(DomainException::class);
        $order->approveAddition();
    }

    public function test_rejection_keeps_the_existing_reference(): void
    {
        $order = new FinalOrder(portions: 10);
        $order->requestAddition(2);
        $order->rejectAddition();

        $this->assertSame(10, $order->portions());
        $this->assertSame(1, $order->version());
        $this->assertNull($order->pendingAddition());
    }

    public function test_dispatch_blocks_a_pending_addition_from_being_applied(): void
    {
        $order = new FinalOrder(portions: 10);
        $order->requestAddition(2);

        $this->assertSame(10, $order->dispatch());

        try {
            $order->approveAddition();
            $this->fail('Tambahan tidak boleh diterapkan setelah berangkat.');
        } catch (DomainException) {
            $this->assertSame(10, $order->portions());
            $this->assertSame(1, $order->version());
        }
    }

    public function test_new_addition_cannot_be_requested_after_dispatch(): void
    {
        $order = new FinalOrder(portions: 10);
        $order->dispatch();

        $this->expectException(DomainException::class);
        $order->requestAddition(2);
    }

    public function test_addition_must_be_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FinalOrder(portions: 10))->requestAddition(0);
    }
}
