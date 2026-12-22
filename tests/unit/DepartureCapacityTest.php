<?php
use PHPUnit\Framework\TestCase;
use AmirBooking\Core\AvailabilityEngine;
use AmirBooking\Core\BookingManager;
use AmirBooking\Core\Departures;

/** Cupo compartido por fecha (40 entre dos puntos de encuentro) y mínimo por salida. */
final class DepartureCapacityTest extends TestCase {

    protected function setUp(): void {
        $GLOBALS['wpdb'] = new FakeWpdb();
        $GLOBALS['__amir_test_options'] = [];
    }

    private function tour( array $extra = [] ): object {
        return (object) array_merge( [
            'id' => 8, 'price_model' => 'percapita', 'max_capacity' => 40, 'min_passengers' => 1,
            'status' => 'active', 'fixed_date' => null, 'departure_max_pax' => 40,
        ], $extra );
    }

    /** $schedule: ocupados en el horario; $date: ocupados en toda la fecha. */
    private function check( object $tour, int $schedule, int $date, int $schedule_id = 2 ) {
        $GLOBALS['wpdb']->tour_row            = $tour;
        $GLOBALS['wpdb']->var_result_by_query = [ 'AS date_pax' => $date, 'schedule_id' => $schedule ];
        return ( new AvailabilityEngine() )->check( 8, '2099-06-12', $schedule_id );
    }

    public function test_shared_cap_limits_a_schedule_with_free_seats(): void {
        $result = $this->check( $this->tour(), 5, 35 );
        $this->assertTrue( $result->available );
        $this->assertSame( 5, $result->slots_remaining );
    }

    public function test_full_date_closes_every_schedule(): void {
        $this->assertFalse( $this->check( $this->tour(), 0, 40 )->available );
    }

    public function test_schedule_cap_still_applies_when_tighter(): void {
        $this->assertSame( 2, $this->check( $this->tour( [ 'max_capacity' => 25 ] ), 23, 30 )->slots_remaining );
    }

    public function test_shared_cap_works_without_a_per_schedule_cap(): void {
        $this->assertSame( 10, $this->check( $this->tour( [ 'max_capacity' => 0 ] ), 30, 30 )->slots_remaining );
    }

    public function test_without_shared_cap_other_schedules_do_not_count(): void {
        $this->assertSame( 35, $this->check( $this->tour( [ 'departure_max_pax' => 0 ] ), 5, 60 )->slots_remaining );
    }

    private function book( object $tour, int $schedule, int $date, int $adults ) {
        $GLOBALS['wpdb']->tour_row   = (object) array_merge( (array) $tour, [ 'custom_quote' => 0 ] );
        $GLOBALS['wpdb']->price_rows = [
            (object) [ 'person_type' => 'adult', 'group_min' => null, 'group_max' => null, 'price_mxn' => 200.00 ],
        ];
        // La primera lectura (motor) ve lugar libre; la lectura con bloqueo ve $date: simula otra compra simultánea.
        $GLOBALS['wpdb']->var_result_by_query = [ 'AS departure_pax' => $date, 'AS date_pax' => 0, 'schedule_id' => $schedule ];
        $manager = new BookingManager();
        return $manager->create_pending( [
            'tour_id' => 8, 'schedule_id' => 2, 'date' => '2099-06-12', 'adults' => $adults, 'children' => 0, 'babies' => 0,
            'customer_name' => 'A', 'customer_email' => 'a@example.test', 'policy_accepted' => true, 'terms_accepted' => true,
        ] );
    }

    public function test_locked_recheck_rejects_when_the_date_filled_up_meanwhile(): void {
        $result = $this->book( $this->tour(), 0, 39, 2 );
        $this->assertFalse( $result->success );
        $this->assertSame( 'Solo quedan 1 cupos disponibles', $result->error );
        $this->assertContains( 'ROLLBACK', $GLOBALS['wpdb']->queries );
    }

    // ── Mínimo por salida ────────────────────────────────────────────────

    public function test_pax_groups_statuses(): void {
        $GLOBALS['wpdb']->booking_rows = [
            (object) [ 'status' => 'confirmed', 'pax' => '9' ],
            (object) [ 'status' => 'pending', 'pax' => '2' ],
            (object) [ 'status' => 'awaiting_payment', 'pax' => '1' ],
            (object) [ 'status' => 'cancellation_requested', 'pax' => '4' ],
        ];
        $this->assertSame( [ 'confirmed' => 9, 'pending' => 3, 'cancel_requested' => 4 ], Departures::pax( 8, '2099-06-12' ) );
    }

    public function test_fixed_date_tour_operates_only_that_date_unless_booked(): void {
        $tour   = $this->tour( [ 'fixed_date' => '2099-06-12' ] );
        $engine = new AvailabilityEngine();
        $this->assertTrue( Departures::operates_on( $tour, '2099-06-12', $engine ) );
        $this->assertFalse( Departures::operates_on( $tour, '2099-06-13', $engine ) );
    }
}
