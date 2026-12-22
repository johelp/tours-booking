<?php
use PHPUnit\Framework\TestCase;
use AmirBooking\Core\BookingManager;
use AmirBooking\Core\CancellationPolicy;

/**
 * Política de cancelación por tour. Casos reales de Visit Sicily Experiences:
 * bus compartido 7 días / 48 horas y experiencias privadas 14 / 7 días.
 */
final class CancellationPolicyTest extends TestCase {

    private string $previous_tz;

    protected function setUp(): void {
        $this->previous_tz = date_default_timezone_get();
        date_default_timezone_set( 'Europe/Rome' );
        $GLOBALS['wpdb'] = new FakeWpdb();
    }

    protected function tearDown(): void {
        date_default_timezone_set( $this->previous_tz );
    }

    private function bus(): CancellationPolicy {
        return CancellationPolicy::from_array( [
            'full'    => [ 'value' => 7, 'unit' => 'days' ],
            'partial' => [ 'value' => 48, 'unit' => 'hours', 'pct' => 50 ],
        ] );
    }

    private function private_experience(): CancellationPolicy {
        return CancellationPolicy::from_array( [
            'full'    => [ 'value' => 14, 'unit' => 'days' ],
            'partial' => [ 'value' => 7, 'unit' => 'days', 'pct' => 50 ],
        ] );
    }

    private function at( string $local ): DateTimeImmutable {
        return new DateTimeImmutable( $local, new DateTimeZone( 'Europe/Rome' ) );
    }

    private function pct( CancellationPolicy $p, string $requested, string $date = '2027-06-12', ?string $time = '08:00:00' ): int {
        return $p->evaluate( $date, $time, $this->at( $requested ) )['refund_pct'];
    }

    // ── Bus compartido: 7 días / 48 horas ────────────────────────────────

    public function test_bus_seven_calendar_days_before_is_full_even_late_at_night(): void {
        $this->assertSame( 100, $this->pct( $this->bus(), '2027-06-05 23:59:00' ) );
    }

    public function test_bus_six_days_before_is_half(): void {
        $this->assertSame( 50, $this->pct( $this->bus(), '2027-06-06 00:00:00' ) );
    }

    public function test_bus_exactly_48_hours_before_departure_is_half(): void {
        $this->assertSame( 50, $this->pct( $this->bus(), '2027-06-10 08:00:00' ) );
    }

    public function test_bus_one_minute_inside_48_hours_is_nothing(): void {
        $this->assertSame( 0, $this->pct( $this->bus(), '2027-06-10 08:01:00' ) );
    }

    public function test_bus_deadline_follows_the_booked_departure_time(): void {
        // Misma hora de pedido: Taormina sale 07:30 (ya dentro de las 48 h), Catania 08:15 (todavía no).
        $this->assertSame( 0, $this->pct( $this->bus(), '2027-06-10 08:00:00', '2027-06-12', '07:30:00' ) );
        $this->assertSame( 50, $this->pct( $this->bus(), '2027-06-10 08:00:00', '2027-06-12', '08:15:00' ) );
    }

    public function test_hours_without_schedule_count_from_midnight(): void {
        $this->assertSame( 50, $this->pct( $this->bus(), '2027-06-10 00:00:00', '2027-06-12', null ) );
        $this->assertSame( 0, $this->pct( $this->bus(), '2027-06-10 00:01:00', '2027-06-12', null ) );
    }

    public function test_hours_are_real_hours_across_daylight_saving_change(): void {
        // Italia adelanta el reloj el 28/03/2027 a las 02:00: 48 h reales
        // antes del 29/03 08:00 son el 27/03 a las 07:00.
        $this->assertSame( 50, $this->pct( $this->bus(), '2027-03-27 07:00:00', '2027-03-29' ) );
        $this->assertSame( 0, $this->pct( $this->bus(), '2027-03-27 07:01:00', '2027-03-29' ) );
    }

    public function test_request_time_in_another_timezone_is_converted(): void {
        $utc = new DateTimeImmutable( '2027-06-10 06:00:00', new DateTimeZone( 'UTC' ) ); // 08:00 en Roma
        $this->assertSame( 50, $this->bus()->evaluate( '2027-06-12', '08:00:00', $utc )['refund_pct'] );
    }

    // ── Privadas: 14 / 7 días ────────────────────────────────────────────

    public function test_private_tiers(): void {
        $p = $this->private_experience();
        $this->assertSame( 100, $this->pct( $p, '2027-05-29 20:00:00' ) ); // 14 días
        $this->assertSame( 50, $this->pct( $p, '2027-05-30 09:00:00' ) );  // 13 días
        $this->assertSame( 50, $this->pct( $p, '2027-06-05 23:00:00' ) );  // 7 días
        $this->assertSame( 0, $this->pct( $p, '2027-06-06 00:00:00' ) );   // 6 días
    }

    public function test_after_the_tour_date_there_is_no_refund(): void {
        $zero = CancellationPolicy::from_array( [ 'full' => [ 'value' => 0, 'unit' => 'days' ] ] );
        $this->assertSame( 100, $this->pct( $zero, '2027-06-12 18:00:00' ) );
        $this->assertSame( 'past', $zero->evaluate( '2027-06-12', null, $this->at( '2027-06-13 00:00:00' ) )['tier'] );
    }

    // ── Default y validación ─────────────────────────────────────────────

    public function test_empty_or_broken_storage_means_standard_policy(): void {
        foreach ( [ null, '', 'no es json', '{"full":{"value":-1,"unit":"days"}}' ] as $raw ) {
            $this->assertTrue( CancellationPolicy::from_json( $raw )->is_standard() );
        }
    }

    public function test_standard_policy_is_stored_as_null(): void {
        $this->assertNull( CancellationPolicy::standard()->to_storage() );
        $this->assertNotNull( $this->bus()->to_storage() );
        $this->assertSame( $this->bus()->to_array(), CancellationPolicy::from_json( $this->bus()->to_storage() )->to_array() );
    }

    public function test_incoherent_policies_are_rejected(): void {
        $base = [ 'full' => [ 'value' => 2, 'unit' => 'days' ] ];
        // Parcial igual o más lejano que el total.
        $this->assertNull( CancellationPolicy::from_array( $base + [ 'partial' => [ 'value' => 48, 'unit' => 'hours', 'pct' => 50 ] ] ) );
        // Porcentaje fuera de rango.
        $this->assertNull( CancellationPolicy::from_array( $base + [ 'partial' => [ 'value' => 1, 'unit' => 'days', 'pct' => 100 ] ] ) );
        $this->assertNull( CancellationPolicy::from_array( $base + [ 'partial' => [ 'value' => 1, 'unit' => 'days', 'pct' => 0 ] ] ) );
        // Unidad o valor inválidos.
        $this->assertNull( CancellationPolicy::from_array( [ 'full' => [ 'value' => 7, 'unit' => 'weeks' ] ] ) );
        $this->assertNull( CancellationPolicy::from_array( [ 'full' => [ 'value' => '1.5', 'unit' => 'days' ] ] ) );
        $this->assertNull( CancellationPolicy::from_array( [ 'full' => [ 'value' => '', 'unit' => 'days' ] ] ) );
    }

    // ── Textos ───────────────────────────────────────────────────────────

    public function test_lines_describe_the_policy(): void {
        $this->assertSame( [
            'full'    => '7 days or more before: full refund',
            'partial' => 'Less than 7 days and at least 48 hours before: 50% refund',
            'none'    => 'Less than 48 hours before: no refund',
        ], $this->bus()->lines( 'en' ) );
        $this->assertSame( 'Meno di 14 giorni e almeno 7 giorni prima: rimborso del 50%', $this->private_experience()->lines( 'it' )['partial'] );
        $this->assertSame( 'Menos de 7 días antes: sin reembolso', $this->private_experience()->lines( 'es' )['none'] );
        $this->assertSame( $this->bus()->lines( 'en' ), $this->bus()->lines( 'fr' ) );
    }

    // ── Integración con BookingManager ───────────────────────────────────

    private function booking( array $extra = [] ): object {
        return (object) array_merge( [
            'id' => 5, 'booking_ref' => 'AMIR-2027-00005', 'status' => 'confirmed', 'internal_notes' => '',
            'total_mxn' => 400.0, 'deposit_pct' => 0, 'tour_date' => '2099-06-12', 'schedule_id' => 3,
            'booking_source' => 'direct', 'gateway_charge_id' => 'ch_1', 'stripe_charge_id' => 'ch_1',
            'confirmed_at' => '2027-01-01 10:00:00', 'cancellation_policy' => $this->bus()->to_storage(),
            'cancellation_requested_at' => null,
        ], $extra );
    }

    public function test_refund_uses_the_policy_snapshot_and_departure_time(): void {
        $GLOBALS['wpdb']->var_result_by_query = [ 'amir_tour_schedules' => '08:00:00' ];
        $refund = ( new BookingManager() )->preview_refund(
            $this->booking( [ 'tour_date' => '2027-06-12' ] ), 'client', $this->at( '2027-06-10 07:59:00' )
        );
        $this->assertSame( 50, $refund['charge_pct'] );
        $this->assertSame( 200.0, $refund['refund_mxn'] );
    }

    public function test_operator_cancellation_ignores_the_policy(): void {
        $refund = ( new BookingManager() )->preview_refund(
            $this->booking( [ 'tour_date' => '2027-06-12' ] ), 'min_pax', $this->at( '2027-06-12 07:00:00' )
        );
        $this->assertSame( 400.0, $refund['refund_mxn'] );
    }

    public function test_cancel_applies_the_time_the_request_arrived(): void {
        $GLOBALS['wpdb']->booking_row         = $this->booking( [ 'tour_date' => '2020-06-12' ] );
        $GLOBALS['wpdb']->var_result_by_query = [ 'amir_tour_schedules' => '08:00:00' ];

        // El tour ya pasó, pero el pedido llegó 10 días antes.
        $result = ( new BookingManager() )->cancel( 5, 'client', '', '2020-06-02T10:00' );

        $this->assertTrue( $result->success );
        $this->assertSame( 400.0, $result->total_mxn );
        $data = $GLOBALS['wpdb']->update_on( 'amir_bookings' );
        $this->assertSame( '2020-06-02 10:00:00', $data['cancellation_requested_at'] );
        $this->assertSame( 'cancelled_client', $data['status'] );
    }

    public function test_approving_a_request_uses_the_stored_request_time(): void {
        $GLOBALS['wpdb']->booking_row = $this->booking( [
            'tour_date' => '2020-06-12', 'status' => 'cancellation_requested',
            'cancellation_requested_at' => '2020-06-08 09:00:00',
        ] );
        $GLOBALS['wpdb']->var_result_by_query = [ 'amir_tour_schedules' => '08:00:00' ];

        $result = ( new BookingManager() )->cancel( 5, 'client' );

        $this->assertSame( 200.0, $result->total_mxn );
        $this->assertSame( 50, $GLOBALS['wpdb']->update_on( 'amir_bookings' )['cancellation_policy_pct'] );
    }

    public function test_future_or_garbage_request_time_is_rejected(): void {
        $GLOBALS['wpdb']->booking_row = $this->booking();
        foreach ( [ '2098-01-01T10:00', 'ayer', '2027-02-31 10:00' ] as $bad ) {
            $this->assertFalse( ( new BookingManager() )->cancel( 5, 'client', '', $bad )->success, $bad );
        }
        $this->assertSame( [], $GLOBALS['wpdb']->updates );
    }

    public function test_unpaid_booking_has_nothing_to_refund(): void {
        $GLOBALS['wpdb']->booking_row = $this->booking( [
            'status' => 'cancellation_requested', 'gateway_charge_id' => '', 'stripe_charge_id' => '',
            'confirmed_at' => null, 'cancellation_requested_at' => '2020-01-01 10:00:00',
        ] );
        $result = ( new BookingManager() )->cancel( 5, 'client' );
        $this->assertSame( 0.0, $result->total_mxn );
    }

    public function test_snapshot_for_tour_is_null_for_the_standard_policy(): void {
        $GLOBALS['wpdb']->var_result = null;
        $this->assertNull( CancellationPolicy::snapshot_for_tour( 1 ) );
        $GLOBALS['wpdb']->var_result = $this->bus()->to_storage();
        $this->assertSame( $this->bus()->to_storage(), CancellationPolicy::snapshot_for_tour( 1 ) );
    }
}
