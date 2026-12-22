<?php
namespace AmirBooking\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Fechas que ve el cliente en emails y vouchers.
 *
 * Inglés (y cualquier idioma que no sea español) en formato americano — "April 14, 2027", mes primero —
 * y español como "14 de abril de 2027". Independiente del locale de WordPress y del formato de fecha del
 * sitio, para que la misma reserva se vea igual en el email, el voucher y el PDF.
 */
class DateFormat {

    private const MONTHS_EN = [ 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
    private const MONTHS_ES = [ 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' ];

    /** 'YYYY-MM-DD' (o 'YYYY-MM-DD HH:MM:SS') → fecha legible. Si no se puede interpretar, devuelve el texto original. */
    public static function display( ?string $iso, string $lang = 'en' ): string {
        $iso = trim( (string) $iso );
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m ) ) {
            return $iso;
        }
        [ , $y, $mo, $d ] = $m;
        $mo = (int) $mo;
        $d  = (int) $d;
        if ( $mo < 1 || $mo > 12 ) {
            return $iso;
        }
        if ( $lang === 'es' ) {
            return $d . ' de ' . self::MONTHS_ES[ $mo - 1 ] . ' de ' . $y;
        }
        return self::MONTHS_EN[ $mo - 1 ] . ' ' . $d . ', ' . $y;
    }

    /** Fecha corta numérica: americana (MM/DD/YYYY) salvo español (DD/MM/YYYY). */
    public static function numeric( ?string $iso, string $lang = 'en' ): string {
        $ts = ( $iso && preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $iso ) ) ? strtotime( (string) $iso ) : false;
        if ( ! $ts ) {
            return (string) $iso;
        }
        return date( $lang === 'es' ? 'd/m/Y' : 'm/d/Y', $ts );
    }
}
