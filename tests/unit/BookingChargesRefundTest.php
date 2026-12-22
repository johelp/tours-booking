<?php
use PHPUnit\Framework\TestCase;
use AmirBooking\Core\BookingManager;

/** Cobros adicionales: cuánto hay para devolver, de qué cargo sale y qué queda a mano. */
final class BookingChargesRefundTest extends TestCase {

    protected function setUp(): void {
        $GLOBALS['wpdb'] = new class extends FakeWpdb {
            public array $charge_rows = [];
            public function get_results( string $query ): array {
                return str_contains( $query, 'amir_booking_charges' ) ? $this->charge_rows : parent::get_results( $query );
            }
        };
    }

    private function booking( array $extra = [] ): object {
        return (object) array_merge( [
            'id' => 5, 'status' => 'confirmed', 'total_mxn' => 1000.0, 'deposit_pct' => 0, 'balance_paid_at' => null,
            'partial_refunded_mxn' => 0.0, 'gateway_charge_id' => 'ch_main', 'stripe_charge_id' => 'ch_main',
            'payment_gateway' => 'stripe', 'booking_source' => 'direct', 'tour_date' => '2099-01-01', 'schedule_id' => 0,
        ], $extra );
    }

    private function charge( float $amount, array $extra = [] ): object {
        return (object) array_merge( [
            'id' => 1, 'booking_id' => 5, 'kind' => 'extra', 'status' => 'paid', 'amount_mxn' => $amount, 'refunded_mxn' => 0.0,
            'paid_at' => '2027-01-01 10:00:00', 'gateway_charge_id' => 'ch_extra', 'payment_gateway' => 'stripe',
        ], $extra );
    }

    private function amounts( array $parts ): array {
        return array_map( fn( $p ) => [ $p['amount'], $p['charge']->gateway_charge_id ?? ( $p['cash'] ? 'cash' : 'booking' ) ], $parts );
    }

    public function test_paid_charges_are_part_of_what_a_cancellation_returns(): void {
        $GLOBALS['wpdb']->charge_rows = [
            $this->charge( 120.0 ),
            $this->charge( 50.0, [ 'id' => 2, 'status' => 'pending', 'paid_at' => null ] ),
            $this->charge( 70.0, [ 'id' => 3, 'status' => 'void', 'paid_at' => null ] ),
        ];
        $m = new BookingManager();
        $this->assertSame( 1120.0, $m->charged_amount( $this->booking() ) );
        $this->assertSame( 1120.0, $m->preview_refund( $this->booking(), 'weather' )['refund_mxn'] );
    }

    public function test_half_refund_is_split_per_charge_and_adds_up(): void {
        $GLOBALS['wpdb']->charge_rows = [ $this->charge( 33.33 ) ];
        $m       = new BookingManager();
        $booking = $this->booking( [ 'total_mxn' => 100.01 ] );
        $total   = round( $m->charged_amount( $booking ) * 0.5, 2 );
        $parts   = $m->split_refund( $booking, $total, 50 );
        $this->assertSame( $total, round( array_sum( array_column( $parts, 'amount' ) ), 2 ) );
        $this->assertSame( [ 'booking', 'ch_extra' ], array_column( $this->amounts( $parts ), 1 ) );
    }

    public function test_balance_collected_in_person_is_refunded_by_hand(): void {
        $m       = new BookingManager();
        $booking = $this->booking( [ 'deposit_pct' => 20, 'balance_paid_at' => '2027-01-01 10:00:00' ] );
        $this->assertSame( [ [ 200.0, 'booking' ], [ 800.0, 'cash' ] ], $this->amounts( $m->split_refund( $booking, 1000.0, 100 ) ) );
        $this->assertSame( 800.0, $m->manual_part( $booking, 1000.0, 100 ) );
    }

    public function test_balance_paid_online_goes_back_to_its_own_charge(): void {
        $GLOBALS['wpdb']->charge_rows = [ $this->charge( 800.0, [ 'kind' => 'balance', 'gateway_charge_id' => 'ch_balance' ] ) ];
        $m       = new BookingManager();
        $booking = $this->booking( [ 'deposit_pct' => 20, 'balance_paid_at' => '2027-01-01 10:00:00' ] );
        $this->assertSame( [ [ 200.0, 'booking' ], [ 800.0, 'ch_balance' ] ], $this->amounts( $m->split_refund( $booking, 1000.0, 100 ) ) );
        $this->assertSame( 0.0, $m->manual_part( $booking, 1000.0, 100 ) );
    }

    public function test_extras_already_refunded_are_not_returned_twice(): void {
        $booking = $this->booking( [ 'deposit_pct' => 10, 'balance_paid_at' => '2027-01-01 10:00:00', 'partial_refunded_mxn' => 150.0 ] );
        // Depósito 100 + saldo en efectivo 900, con 150 ya devueltos: quedan 850.
        $this->assertSame( 850.0, ( new BookingManager() )->charged_amount( $booking ) );
    }

    public function test_charge_taken_in_cash_counts_as_manual(): void {
        $GLOBALS['wpdb']->charge_rows = [ $this->charge( 60.0, [ 'payment_gateway' => 'manual', 'gateway_charge_id' => 'manual' ] ) ];
        $this->assertSame( 60.0, ( new BookingManager() )->manual_part( $this->booking(), 1060.0, 100 ) );
    }
}
