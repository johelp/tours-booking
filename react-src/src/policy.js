/**
 * Política de cancelación propia de un tour (campo `cancellation_policy` de la
 * API de tours, ver CancellationPolicy en PHP). Con la política estándar estas
 * funciones devuelven null / las líneas de siempre: cada widget sigue mostrando
 * el texto configurado por el operador o el texto por defecto.
 */
export function policyLines( policy, lang ) {
	if ( ! policy || policy.is_standard ) return null;
	const lines = policy.lines?.[ lang ] || policy.lines?.en || [];
	if ( ! lines.length ) return null;
	return lines.map( ( text, i ) => `${ i === 0 ? '✓' : i === lines.length - 1 ? '✕' : '▸' } ${ text }` );
}

/**
 * Checkout con carrito: si algún tour tiene política propia, se muestra la de
 * cada tour bajo su nombre; el resto de la compra conserva `standard`.
 */
export function cartPolicyLines( cart, lang, standard ) {
	const tours = cart.filter( c => c.type === 'tour' );
	if ( ! tours.some( c => policyLines( c.cancellationPolicy, lang ) ) ) return standard;

	const out = [];
	const seen = new Set();
	tours.forEach( c => {
		if ( seen.has( c.tour_id ) ) return;
		seen.add( c.tour_id );
		out.push( `${ c.name }:`, ...( policyLines( c.cancellationPolicy, lang ) || standard ) );
	} );
	if ( cart.some( c => c.type !== 'tour' ) ) {
		out.push( lang === 'en' ? 'Rest of your purchase:' : 'Resto de tu compra:', ...standard );
	}
	return out;
}
