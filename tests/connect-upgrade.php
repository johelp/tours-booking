<?php
// Simulate the 5.13.22 booking_source schema in a disposable temporary table.
if (PHP_SAPI !== 'cli' || getenv('TF_TEST_DISPOSABLE') !== 'yes') exit(1);
$_SERVER['HTTP_HOST']='example.invalid';
require getenv('WP_ROOT').'/wp-load.php';
if (wp_get_environment_type() !== 'local') exit(2);
$original = $wpdb->prefix;
$wpdb->prefix = 'test_' . bin2hex(random_bytes(6)) . '_';
$table = $wpdb->prefix.'amir_bookings';
$wpdb->query("CREATE TEMPORARY TABLE {$table} (booking_source enum('direct','tripadvisor','getyourguide','partner','manual','wishlist','date_request') NOT NULL DEFAULT 'direct')");
$wpdb->query("INSERT INTO {$table} VALUES ('date_request'),('wishlist'),('tripadvisor')");
add_filter('pre_option_amir_db_version',static fn()=>'1.45.0');
$updated=false;
add_filter('pre_update_option_amir_db_version',static function($new,$old)use(&$updated){
    $updated=$new===AMIR_DB_VERSION;
    return $old;
},10,2);
\AmirBooking\Core\Installer::maybe_update();
$wpdb->query("INSERT INTO {$table} (booking_source) VALUES ('viator')");
$rows=$wpdb->get_col("SELECT booking_source FROM {$table}");
if (!in_array('equipment_selection',$wpdb->get_col("DESCRIBE {$table}"),true)) throw new Exception('Equipment migration failed');
$wpdb->prefix=$original;
if (!$updated || $rows!==['date_request','wishlist','tripadvisor','viator']) throw new Exception('Source migration failed');
echo "OK upgrade\n";
