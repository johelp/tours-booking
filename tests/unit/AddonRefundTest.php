<?php
use PHPUnit\Framework\TestCase;
use AmirBooking\Core\BookingManager;

/** Anulación de un extra (ej. la subida a 3.000 m suspendida) sin cancelar la reserva. */
final class AddonRefundTest extends TestCase {

    protected function setUp(): void {
        $GLOBALS['wpdb'] = new FakeWpdb();
    }

    private function booking( array $extra = [] ): object {
        return (object) array_merge( [
            'id' => 5, 'booking_ref' => 'AMIR-5', 'status' => 'confirmed', 'item_type' => 'tour', 'booking_source' => 'direct',
            'total_mxn' => 500.0, 'deposit_pct' => 0, 'partial_refunded_mxn' => 0.0,
        ], $extra );
    }

    private function addon( array $extra = [] ): object {
        return (object) array_merge( [ 'id' => 9, 'booking_id' => 5, 'total_mxn' => 100.0, 'name_snapshot' => 'Upgrade', 'refunded_at' => null ], $extra );
    }

    public function test_refunded_extras_reduce_what_a_later_cancellation_returns(): void {
        $refund = ( new BookingManager() )->preview_refund(
            $this->booking( [ 'partial_refunded_mxn' => 100.0, 'tour_date' => '2099-01-01', 'schedule_id' => 0 ] ), 'weather'
        );
        $this->assertSame( 400.0, $refund['refund_mxn'] );
    }

    public function test_blockers(): void {
        $m = new BookingManager();
        $this->assertNull( $m->addon_refund_blocker( $this->booking(), $this->addon() ) );
        $this->assertNotNull( $m->addon_refund_blocker( $this->booking(), $this->addon( [ 'refunded_at' => '2027-01-01 10:00:00' ] ) ) );
        $this->assertNotNull( $m->addon_refund_blocker( $this->booking( [ 'status' => 'pending' ] ), $this->addon() ) );
        $this->assertNotNull( $m->addon_refund_blocker( $this->booking( [ 'status' => 'cancelled_weather' ] ), $this->addon() ) );
        $this->assertNotNull( $m->addon_refund_blocker( $this->booking( [ 'booking_source' => 'getyourguide' ] ), $this->addon() ) );
        $this->assertNotNull( $m->addon_refund_blocker( $this->booking( [ 'deposit_pct' => 20, 'balance_paid_at' => null ] ), $this->addon() ) );
    }

    public function test_refund_returns_the_extra_amount_and_flags_manual_without_gateway_charge(): void {
        $GLOBALS['wpdb'] = new class extends FakeWpdb {
            public ?object $addon_row = null;
            public function get_row( string $query ) {
                return str_contains( $query, 'amir_booking_addons' ) ? $this->addon_row : parent::get_row( $query );
            }
        };
        $GLOBALS['wpdb']->addon_row   = $this->addon();
        $GLOBALS['wpdb']->booking_row = $this->booking();

        $result = ( new BookingManager() )->refund_addon( 9 );

        $this->assertTrue( $result->success );
        $this->assertSame( 100.0, $result->total_mxn );
        $this->assertSame( 'manual', $result->refund_outcome );
    }
}
