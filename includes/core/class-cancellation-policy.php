<?php
namespace AmirBooking\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Política de cancelación de un tour: única fuente de verdad para calcular
 * reembolsos y para redactar los textos que ve el cliente.
 *
 * Dos tramos con reembolso y un tercero sin reembolso:
 *   - total:   se pide con al menos N días u horas de anticipación → 100 %
 *   - parcial: (opcional) con al menos M días u horas → P %
 *   - resto:   0 %
 *
 * Unidades:
 *   - 'days':  días de CALENDARIO entre la fecha del pedido y la del tour
 *              (el criterio que el plugin usó siempre).
 *   - 'hours': horas exactas hasta la salida (fecha del tour + hora de inicio
 *              del horario), en la zona horaria de WordPress. Sin horario se
 *              toma las 00:00 del día del tour (criterio estricto).
 *
 * Los umbrales son inclusivos ("48 horas o más"). Un pedido hecho después de
 * la fecha del tour nunca tiene reembolso.
 *
 * Se guarda como JSON en amir_tours.cancellation_policy y, copiada al crear la
 * reserva, en amir_bookings.cancellation_policy (cambiar el tour no altera lo
 * que un cliente ya aceptó). NULL/vacío = política estándar.
 */
class CancellationPolicy {

    public const DAYS  = 'days';
    public const HOURS = 'hours';

    private const MAX_DAYS = 365;

    /** @var array{value:int,unit:string} */
    private array $full;

    /** @var array{value:int,unit:string,pct:int}|null */
    private ?array $partial;

    private function __construct( array $full, ?array $partial ) {
        $this->full    = $full;
        $this->partial = $partial;
    }

    // ── Construcción ──────────────────────────────────────────────────────

    /** 7 días o más: 100 % · 3 a 6 días: 50 % · menos de 3: sin reembolso. */
    public static function standard(): self {
        return new self(
            [ 'value' => 7, 'unit' => self::DAYS ],
            [ 'value' => 3, 'unit' => self::DAYS, 'pct' => 50 ]
        );
    }

    /** Lee lo guardado en la base. Vacío o ilegible = política estándar. */
    public static function from_json( ?string $json ): self {
        if ( $json === null || trim( $json ) === '' ) {
            return self::standard();
        }
        $data = json_decode( $json, true );
        return ( is_array( $data ) ? self::from_array( $data ) : null ) ?? self::standard();
    }

    /**
     * Valida y construye. Devuelve null si los datos no forman una política
     * coherente (unidad desconocida, valores fuera de rango, porcentaje fuera
     * de 1-99, o tramo parcial que no es más cercano a la salida que el total).
     */
    public static function from_array( array $data ): ?self {
        $full = self::parse_threshold( $data['full'] ?? null );
        if ( $full === null ) {
            return null;
        }

        $partial = null;
        if ( ! empty( $data['partial'] ) ) {
            $partial = self::parse_threshold( $data['partial'] );
            $pct     = $data['partial']['pct'] ?? null;
            if ( $partial === null || ! is_numeric( $pct ) || (int) $pct < 1 || (int) $pct > 99 ) {
                return null;
            }
            if ( self::in_hours( $partial ) >= self::in_hours( $full ) ) {
                return null;
            }
            $partial['pct'] = (int) $pct;
        }

        return new self( $full, $partial );
    }

    private static function parse_threshold( $raw ): ?array {
        if ( ! is_array( $raw ) ) {
            return null;
        }
        $value = $raw['value'] ?? null;
        $unit  = $raw['unit'] ?? '';
        if ( ! in_array( $unit, [ self::DAYS, self::HOURS ], true ) ) {
            return null;
        }
        if ( ! is_numeric( $value ) || (float) $value != (int) $value || (int) $value < 0 ) {
            return null;
        }
        $max = $unit === self::DAYS ? self::MAX_DAYS : self::MAX_DAYS * 24;
        if ( (int) $value > $max ) {
            return null;
        }
        return [ 'value' => (int) $value, 'unit' => $unit ];
    }

    private static function in_hours( array $threshold ): int {
        return $threshold['unit'] === self::DAYS ? $threshold['value'] * 24 : $threshold['value'];
    }

    // ── Consultas ─────────────────────────────────────────────────────────

    public function is_standard(): bool {
        return $this->to_array() === self::standard()->to_array();
    }

    /** ¿Hace falta saber la hora de salida para calcular esta política? */
    public function uses_hours(): bool {
        return $this->full['unit'] === self::HOURS
            || ( $this->partial !== null && $this->partial['unit'] === self::HOURS );
    }

    public function partial_pct(): ?int {
        return $this->partial['pct'] ?? null;
    }

    public function to_array(): array {
        return [ 'full' => $this->full, 'partial' => $this->partial ];
    }

    /** JSON para guardar, o null si es la estándar (así la columna queda NULL). */
    public function to_storage(): ?string {
        return $this->is_standard() ? null : (string) json_encode( $this->to_array() );
    }

    // ── Cálculo ───────────────────────────────────────────────────────────

    /**
     * Último instante (inclusive) en el que un pedido de cancelación todavía
     * entra en cada tramo, en la zona horaria del sitio. Es la base tanto del
     * cálculo como de la vista previa del panel.
     *
     * @return array{full:\DateTimeImmutable,partial:?\DateTimeImmutable}
     */
    public function deadlines( string $tour_date, ?string $time_start = null ): array {
        return [
            'full'    => $this->deadline( $this->full, $tour_date, $time_start ),
            'partial' => $this->partial ? $this->deadline( $this->partial, $tour_date, $time_start ) : null,
        ];
    }

    private function deadline( array $threshold, string $tour_date, ?string $time_start ): \DateTimeImmutable {
        $tz = self::timezone();

        if ( $threshold['unit'] === self::DAYS ) {
            $day = new \DateTimeImmutable( $tour_date . ' 00:00:00', $tz );
            return $day->modify( '-' . $threshold['value'] . ' days' )->setTime( 23, 59, 59 );
        }

        $start = new \DateTimeImmutable( $tour_date . ' ' . ( $time_start ?: '00:00:00' ), $tz );
        // Por timestamp: son horas reales transcurridas, también cuando en el
        // medio hay un cambio de horario de verano.
        return $start->setTimestamp( $start->getTimestamp() - $threshold['value'] * 3600 );
    }

    /**
     * @param string                  $tour_date    'Y-m-d'
     * @param string|null             $time_start   'H:i:s' del horario reservado
     * @param \DateTimeInterface|null $requested_at momento en que llegó el pedido (default: ahora)
     * @return array{tier:string,refund_pct:int} tier: full | partial | none | past
     */
    public function evaluate( string $tour_date, ?string $time_start = null, ?\DateTimeInterface $requested_at = null ): array {
        $requested_at = $requested_at ?? self::now();
        $request_day  = ( new \DateTimeImmutable( '@' . $requested_at->getTimestamp() ) )
            ->setTimezone( self::timezone() )->format( 'Y-m-d' );

        if ( $tour_date < $request_day ) {
            return [ 'tier' => 'past', 'refund_pct' => 0 ];
        }

        $limits = $this->deadlines( $tour_date, $time_start );
        $ts     = $requested_at->getTimestamp();

        if ( $ts <= $limits['full']->getTimestamp() ) {
            return [ 'tier' => 'full', 'refund_pct' => 100 ];
        }
        if ( $limits['partial'] !== null && $ts <= $limits['partial']->getTimestamp() ) {
            return [ 'tier' => 'partial', 'refund_pct' => $this->partial['pct'] ];
        }
        return [ 'tier' => 'none', 'refund_pct' => 0 ];
    }

    public static function timezone(): \DateTimeZone {
        return function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( date_default_timezone_get() );
    }

    public static function now(): \DateTimeImmutable {
        return new \DateTimeImmutable( current_time( 'mysql' ), self::timezone() );
    }

    /**
     * Plazo para pedir un cambio de fecha: el mismo del último tramo con
     * reembolso (después de eso, cambiar de fecha equivaldría a esquivar la
     * política). Devuelve la fecha límite inclusive.
     */
    public function change_deadline( string $tour_date, ?string $time_start = null ): \DateTimeImmutable {
        $limits = $this->deadlines( $tour_date, $time_start );
        return $limits['partial'] ?? $limits['full'];
    }

    // ── Textos ────────────────────────────────────────────────────────────

    /**
     * Las líneas de la política, sin viñetas. 'partial' no aparece si la
     * política no tiene tramo parcial. Idiomas: es, it; cualquier otro, en.
     *
     * @return array{full:string,partial?:string,none:string}
     */
    public function lines( string $lang ): array {
        $lang  = in_array( $lang, [ 'es', 'it' ], true ) ? $lang : 'en';
        $texts = [
            'es' => [
                'full'    => '%s o más antes: reembolso completo',
                'partial' => 'Menos de %1$s y al menos %2$s antes: reembolso del %3$d %%',
                'none'    => 'Menos de %s antes: sin reembolso',
                'anytime' => 'Hasta el día de la experiencia: reembolso completo',
                'after'   => 'Después de la fecha: sin reembolso',
            ],
            'en' => [
                'full'    => '%s or more before: full refund',
                'partial' => 'Less than %1$s and at least %2$s before: %3$d%% refund',
                'none'    => 'Less than %s before: no refund',
                'anytime' => 'Up to the day of the experience: full refund',
                'after'   => 'After the date: no refund',
            ],
            'it' => [
                'full'    => '%s o più prima: rimborso completo',
                'partial' => 'Meno di %1$s e almeno %2$s prima: rimborso del %3$d%%',
                'none'    => 'Meno di %s prima: nessun rimborso',
                'anytime' => 'Fino al giorno dell\'esperienza: rimborso completo',
                'after'   => 'Dopo la data: nessun rimborso',
            ],
        ][ $lang ];

        $full  = $this->duration_label( $this->full, $lang );
        $lines = [
            'full' => $this->full['value'] === 0 ? $texts['anytime'] : sprintf( $texts['full'], $full ),
        ];
        if ( $this->partial ) {
            $partial          = $this->duration_label( $this->partial, $lang );
            $lines['partial'] = sprintf( $texts['partial'], $full, $partial, $this->partial['pct'] );
        }

        $last          = $this->partial ?? $this->full;
        $lines['none'] = $last['value'] === 0
            ? $texts['after']
            : sprintf( $texts['none'], $this->duration_label( $last, $lang ) );

        return $lines;
    }

    private function duration_label( array $threshold, string $lang ): string {
        $words = [
            'es' => [ self::DAYS => [ 'día', 'días' ], self::HOURS => [ 'hora', 'horas' ] ],
            'en' => [ self::DAYS => [ 'day', 'days' ], self::HOURS => [ 'hour', 'hours' ] ],
            'it' => [ self::DAYS => [ 'giorno', 'giorni' ], self::HOURS => [ 'ora', 'ore' ] ],
        ];
        return $threshold['value'] . ' ' . $words[ $lang ][ $threshold['unit'] ][ $threshold['value'] === 1 ? 0 : 1 ];
    }

    /** Forma que consumen la API de tours, el widget y los frontends externos. */
    public function to_api(): array {
        return [
            'is_standard' => $this->is_standard(),
            'full'        => $this->full,
            'partial'     => $this->partial,
            'lines'       => [
                'es' => array_values( $this->lines( 'es' ) ),
                'en' => array_values( $this->lines( 'en' ) ),
                'it' => array_values( $this->lines( 'it' ) ),
            ],
        ];
    }

    // ── Persistencia ──────────────────────────────────────────────────────

    /** La política vigente de un tour, lista para copiar en una reserva nueva (null = estándar). */
    public static function snapshot_for_tour( int $tour_id ): ?string {
        global $wpdb;
        $json = $wpdb->get_var( $wpdb->prepare(
            "SELECT cancellation_policy FROM {$wpdb->prefix}amir_tours WHERE id = %d",
            $tour_id
        ) );
        return self::from_json( is_string( $json ) ? $json : null )->to_storage();
    }
}
