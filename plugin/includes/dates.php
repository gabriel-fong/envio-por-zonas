<?php
/**
 * Fechas de entrega: días hábiles de lunes a viernes, sin feriados, con hora límite de pedidos.
 */

defined( 'ABSPATH' ) || exit;

/** Feriados nacionales del Perú: [ Y-m-d ]. Se calculan aquí, sin servicios externos. */
function epz_national_holidays( $year ) {
	$fixed = [ '01-01', '05-01', '06-07', '06-29', '07-23', '07-28', '07-29', '08-06', '08-30', '10-08', '11-01', '12-08', '12-09', '12-25' ];
	$days  = array_map( function ( $day ) use ( $year ) { return "$year-$day"; }, $fixed );

	// Domingo de Pascua (algoritmo gregoriano anónimo); jueves y viernes santo salen de ahí
	$a = $year % 19;
	$b = intdiv( $year, 100 );
	$c = $year % 100;
	$h = ( 19 * $a + $b - intdiv( $b, 4 ) - intdiv( $b - intdiv( $b + 8, 25 ) + 1, 3 ) + 15 ) % 30;
	$l = ( 32 + 2 * ( $b % 4 ) + 2 * intdiv( $c, 4 ) - $h - $c % 4 ) % 7;
	$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
	$n = $h + $l - 7 * $m + 114;
	$easter = new DateTimeImmutable( sprintf( '%d-%02d-%02d', $year, intdiv( $n, 31 ), $n % 31 + 1 ) );
	$days[] = $easter->modify( '-3 days' )->format( 'Y-m-d' );
	$days[] = $easter->modify( '-2 days' )->format( 'Y-m-d' );
	sort( $days );
	return $days;
}

function epz_is_business_day( DateTimeImmutable $date ) {
	$delivery = epz_settings()['delivery'];
	$day      = $date->format( 'Y-m-d' );
	$holidays = apply_filters( 'epz_holidays', epz_national_holidays( (int) $date->format( 'Y' ) ), (int) $date->format( 'Y' ) );
	if ( in_array( $day, $delivery['closed_days'], true ) || (int) $date->format( 'N' ) > 5 ) return false;
	return ! in_array( $day, $holidays, true ) || in_array( $day, $delivery['worked_days'], true );
}

function epz_next_business_day( DateTimeImmutable $date ) {
	// Tope de un año: si alguien cierra todos los días, la página no se cuelga
	for ( $i = 0; $i < 366; $i++ ) {
		$date = $date->modify( '+1 day' );
		if ( epz_is_business_day( $date ) ) break;
	}
	return $date;
}

/** [ from, to ]: el pedido fuera de hora o en un día no hábil empieza a contar el siguiente día hábil. */
function epz_delivery_dates( $min, $max, ?DateTimeInterface $since = null ) {
	$timezone = wp_timezone();
	$now      = $since ? DateTimeImmutable::createFromInterface( $since )->setTimezone( $timezone ) : new DateTimeImmutable( 'now', $timezone );
	$cutoff   = epz_settings()['delivery']['cutoff'];
	$from     = $now->setTime( 0, 0 );
	if ( ! epz_is_business_day( $from ) || ( '' !== $cutoff && $now->format( 'H:i' ) >= $cutoff ) ) $from = epz_next_business_day( $from );
	for ( $i = 0; $i < $min; $i++ ) $from = epz_next_business_day( $from );
	$to = $from;
	for ( $i = $min; $i < $max; $i++ ) $to = epz_next_business_day( $to );
	return [ $from, $to ];
}

function epz_date_text( DateTimeImmutable $date, $format = 'D j \d\e M' ) {
	return mb_strtolower( wp_date( $format, $date->getTimestamp(), $date->getTimezone() ) );
}

/** «Llega entre el lun 14 y el mar 15 de dic». Con $since (un pedido) no dice «hoy» ni «mañana»: el texto queda en correos. */
function epz_eta_text( $min, $max, ?DateTimeInterface $since = null ) {
	if ( ! is_numeric( $min ) || ! is_numeric( $max ) ) return '';
	$texts         = epz_settings()['texts'];
	[ $from, $to ] = epz_delivery_dates( (int) $min, (int) $max, $since );

	if ( $from == $to ) {
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$key   = 'eta_single';
		if ( ! $since && $from == $today ) $key = 'eta_today';
		if ( ! $since && $from == $today->modify( '+1 day' ) ) $key = 'eta_tomorrow';
		return strtr( $texts[ $key ], [ '{fecha}' => epz_date_text( $from ) ] );
	}
	return strtr( $texts['eta_range'], [
		'{desde}' => epz_date_text( $from, $from->format( 'Y-m' ) === $to->format( 'Y-m' ) ? 'D j' : 'D j \d\e M' ),
		'{hasta}' => epz_date_text( $to ),
	] );
}
