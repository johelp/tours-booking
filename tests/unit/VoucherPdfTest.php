<?php
use AmirBooking\Core\VoucherGenerator;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/includes/core/class-voucher-generator.php';

require_once dirname(__DIR__, 2) . '/includes/core/class-frontend-url.php';
if (!defined('AMIR_PLUGIN_DIR')) {
    define('AMIR_PLUGIN_DIR', dirname(__DIR__, 2) . '/');
}
if (!function_exists('esc_html')) {
    function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_attr')) {
    function esc_attr($s) { return esc_html($s); }
}
if (!function_exists('get_site_url')) {
    function get_site_url(): string { return 'https://example.invalid'; }
}
if (!function_exists('sanitize_file_name')) {
    function sanitize_file_name(string $name): string {
        return basename($name);
    }
}

final class VoucherPdfTest extends TestCase {
    public function test_local_qr_is_embedded_in_pdf(): void {
        if (!extension_loaded('gd')) {
            self::markTestSkipped('Se requiere GD para crear el QR.');
        }
        $generator = new class extends VoucherGenerator {
            public function __construct() {
                $this->upload_dir = sys_get_temp_dir() . '/';
            }
            public string $qr = '';
            public function generate_qr(int $booking_id, string $booking_ref): string {
                return $this->qr = $this->generate_qr_for_url(
                    'https://example.invalid/verify?ref=TF123', bin2hex(random_bytes(16))
                );
            }
        };
        $booking = (object) [
            'id' => 123, 'booking_ref' => 'TF123', 'lang' => 'es',
            'tour_date' => '2027-01-03', 'created_at' => '2026-12-01',
            'adults' => 2, 'children' => 0, 'babies' => 0, 'total_mxn' => 200,
            'customer_name' => 'María Pérez', 'customer_email' => 'test@example.invalid',
            'customer_phone' => '', 'meeting_point_es' => 'Plaza', 'meeting_lat' => '',
            'name_es' => 'Excursión',
        ];
        $file = tempnam(sys_get_temp_dir(), 'voucher');
        try {
            $render = new ReflectionMethod(VoucherGenerator::class, 'generate_with_tcpdf');
            $render->invoke($generator, $booking, $file);
            self::assertFileExists($generator->qr);
            $bytes = file_get_contents($file);
            self::assertStringStartsWith('%PDF-', $bytes);
            self::assertMatchesRegularExpression('~/Subtype\s*/Image~', $bytes);
        } finally {
            unlink($file);
            if ($generator->qr !== '') {
                unlink($generator->qr);
            }
        }
    }
}
