<?php
// Run only with an active TourFlow installation in a disposable, single-site WP.
use AmirBooking\Core\Installer;

if ( PHP_SAPI !== 'cli' || getenv( 'TF_TEST_DISPOSABLE' ) !== 'yes' ) exit(1);
$_SERVER['HTTP_HOST'] = 'example.invalid';
require getenv( 'WP_ROOT' ) . '/wp-load.php';
if ( wp_get_environment_type() !== 'local' || is_multisite() || AMIR_DB_VERSION !== '1.50.0' ) exit(2);

function check_schema( bool $ok, string $message ): void {
    if ( ! $ok ) throw new RuntimeException( $message );
}

$original = $wpdb->prefix;
$prefix = 'test_' . bin2hex( random_bytes( 8 ) ) . '_';
$bookings = $prefix . 'amir_bookings';
$prices = $prefix . 'amir_prices';
$tours = $prefix . 'amir_tours';
$version = '0.0.0';
add_filter( 'pre_option_amir_db_version', static function () use ( &$version ) { return $version; } );
add_filter( 'pre_update_option_amir_db_version', static function ( $new, $old ) use ( &$version ) {
    $version = $new;
    return $old;
}, 10, 2 );
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'pre_http_request', static fn() => new WP_Error( 'offline' ) );
$tables = static fn() => $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) );
$columns = static function () use ( $tables, $wpdb ) {
    $result = [];
    foreach ( $tables() as $table ) {
        $result[$table] = $wpdb->get_col( "DESCRIBE {$table}" );
        sort( $result[$table] );
    }
    return $result;
};
$sql = static function ( $query ) use ( $wpdb ) {
    check_schema( $wpdb->query( $query ) !== false, $wpdb->last_error ?: $query );
};
check_schema( ! $tables(), 'Prefix collision' );
$wpdb->prefix = $prefix;
try {
    Installer::activate_for_blog( get_current_blog_id() );
    $expected = $columns();
    check_schema( count( $expected ) === 17 && $version === '1.50.0', 'Fresh activation' );
    check_schema( in_array( 'equipment_selection', $expected[$bookings], true )
        && in_array( 'hold_until_utc', $expected[$bookings], true )
        && in_array( 'option_stock', $expected[$prices], true ), 'Fresh columns' );
    echo "OK fresh activation (17 tables)\n";

    $sql( "INSERT INTO {$bookings} (booking_ref,tour_date,booking_source,status) VALUES
        ('TEST1','2030-01-01','date_request','payment_expired'),
        ('TEST2','2030-01-01','wishlist','date_requested'),
        ('TEST3','2030-01-01','tripadvisor','confirmed')" );
    $sql( "INSERT INTO {$prices} (tour_id) VALUES (1)" );
    foreach ( [
        'baseline'   => [ '1.45.0', false, false, false ],
        'viator'     => [ '1.46.0', true,  false, false ],
        'prices'     => [ '1.46.0', false, false, false ],
        'production' => [ '1.47.0', false, true,  false ],
        'operations' => [ '1.47.0', true,  false, true ],
        'equipment' => [ '1.48.0', true, true, true ],
        'holds' => [ '1.49.0', true, true, true ],
        'incomplete' => [ '1.50.0', false, false, false ],
    ] as $case => [ $version, $viator, $stock, $equipment ] ) {
        if ($case !== 'holds') $sql( "ALTER TABLE {$bookings} DROP COLUMN hold_until_utc" );
        $source = "'direct','tripadvisor','getyourguide','partner','manual','wishlist','date_request','custom'";
        if ( $viator ) $source .= ",'viator'";
        $sql( "ALTER TABLE {$bookings} MODIFY booking_source ENUM({$source}) NOT NULL DEFAULT 'direct'" );
        $sql( $stock ? "UPDATE {$prices} SET option_stock=7" : "ALTER TABLE {$prices} DROP COLUMN option_stock" );
        $sql( $equipment ? "UPDATE {$bookings} SET equipment_selection='saved'" : "ALTER TABLE {$bookings} DROP COLUMN equipment_selection" );
        if ( $case === 'baseline' ) $sql( "ALTER TABLE {$bookings} DROP COLUMN marketing_opt_in_at" );
        if ( $case === 'prices' ) {
            $sql( "ALTER TABLE {$prices} MODIFY person_type ENUM('adult','child','baby','group','option') NOT NULL DEFAULT 'adult'" );
            $sql( "UPDATE {$prices} SET person_type='option'" );
            $sql( "ALTER TABLE {$tours} MODIFY price_model ENUM('percapita','group','fixed_options') NOT NULL DEFAULT 'percapita'" );
        }
        Installer::maybe_update();
        check_schema( $version === '1.50.0' && $columns() === $expected, $case . ' migration' );
        $ddl = [];
        $capture = static function ( $query ) use ( &$ddl ) {
            if ( preg_match( '/^ALTER TABLE/i', trim( $query ) ) ) $ddl[] = $query;
            return $query;
        };
        add_filter( 'query', $capture );
        Installer::activate_for_blog( get_current_blog_id() );
        remove_filter( 'query', $capture );
        check_schema( ! $ddl, $case . ' repeated ALTER' );
        $type = $wpdb->get_row( "SHOW COLUMNS FROM {$bookings} WHERE Field='booking_source'" )->Type;
        check_schema( str_contains( $type, "'custom','viator','octo'" ), 'Preserve/append sources' );
        check_schema( $wpdb->get_col( "SELECT booking_source FROM {$bookings} ORDER BY id" ) === [ 'date_request','wishlist','tripadvisor' ], 'Sources' );
        check_schema( $wpdb->get_col( "SELECT status FROM {$bookings} ORDER BY id" ) === [ 'payment_expired','date_requested','confirmed' ], 'Status' );
        check_schema( $wpdb->get_var( "SELECT option_stock FROM {$prices}" ) === ( $stock ? '7' : null ), 'Stock' );
        check_schema( $wpdb->get_var( "SELECT equipment_selection FROM {$bookings}" ) === ( $equipment ? 'saved' : null ), 'Selection' );
        if ( $stock || $case === 'prices' ) {
            check_schema( $wpdb->get_var( "SELECT person_type FROM {$prices}" ) === 'option', 'Price option' );
            check_schema( str_contains( $wpdb->get_row( "SHOW COLUMNS FROM {$tours} WHERE Field='price_model'" )->Type, 'fixed_options' ), 'Price model' );
        }
        echo "OK {$case} and reactivation\n";
    }

    $version = '1.49.0';
    $sql( "ALTER TABLE {$bookings} MODIFY booking_source ENUM('direct','date_request','wishlist','tripadvisor','custom') NOT NULL DEFAULT 'direct'" );
    $block_source = static fn($query) => str_contains($query,"ALTER TABLE {$bookings} MODIFY COLUMN booking_source") ? 'SELECT 1' : $query;
    add_filter('query',$block_source);
    Installer::maybe_update();
    remove_filter('query',$block_source);
    check_schema($version==='1.49.0','Version advanced despite failed source migration');
    Installer::maybe_update();
    $type=$wpdb->get_row("SHOW COLUMNS FROM {$bookings} WHERE Field='booking_source'")->Type;
    check_schema($version==='1.50.0' && str_contains($type,"'octo'"),'Retry OCTO source migration');
    echo "OK source failure and retry\n";

    $version = '1.47.0';
    $sql( "ALTER TABLE {$bookings} DROP COLUMN equipment_selection" );
    $block = static fn( $query ) => str_contains( $query, "ALTER TABLE {$bookings} ADD COLUMN equipment_selection" ) ? 'SELECT 1' : $query;
    add_filter( 'query', $block );
    Installer::activate_for_blog( get_current_blog_id() );
    remove_filter( 'query', $block );
    check_schema( $version === '1.47.0', 'Wrong version after failed ALTER' );
    Installer::maybe_update();
    check_schema( $version === '1.50.0' && $columns() === $expected, 'Retry failed' );
    echo "OK failed ALTER and retry\n";
} finally {
    $wpdb->prefix = $original;
    foreach ( $tables() as $table ) {
        if ( str_starts_with( $table, $prefix ) ) $wpdb->query( "DROP TABLE `{$table}`" );
    }
}
