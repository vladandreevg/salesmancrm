<?php
/* ============================ */
/*         SalesMan CRM         */
/* ============================ */
/* (C) 2016 Vladislav Andreev   */
/*       SalesMan Project       */
/*        www.isaler.ru         */
/*        ver. 2017.x           */
/* ============================ */

/**
 * Кэш каталога отчетов (reportDB.json с сайта вендора) для страницы «Отчеты»
 * и редактора отчетов.
 *
 * Значение каталога уходит прямо в JS (`var $base = ...`), поэтому в кэше и в выводе
 * обязан быть валидный JSON. 19.11.2026 salesman.pro начал отдавать 403 и HTML-страницу
 * ошибки; она была сохранена в cash/reports.json «как есть», страница вывела
 * `var $base = <!DOCTYPE HTML...>`, синтаксическая ошибка убила весь <script> — и
 * «Сформировать» падало с `Uncaught ReferenceError: generateReport is not defined`.
 *
 * Правила:
 *  - сырой текст никогда не попадает ни в кэш, ни в вывод без json_decode;
 *  - неудачная загрузка не затирает ранее валидный кэш;
 *  - заглушка "{}" считается устаревшей через сутки (источник мог моргнуть),
 *    полноценный каталог — через 30 дней.
 */

if ( !defined( 'REPORT_BASE_TTL' ) ) {

	define( 'REPORT_BASE_TTL', 30 * 86400 );
	define( 'REPORT_BASE_TTL_EMPTY', 86400 );

}

/**
 * Загрузчик по умолчанию — ядровой sendRequestStream().
 *
 * @param string $url
 *
 * @return string
 */
function report_base_fetch($url) {

	if ( function_exists( 'sendRequestStream' ) ) {
		return (string)sendRequestStream( $url );
	}

	return '';

}

/**
 * Приводит любой текст кета к валидному JSON объекта каталога.
 * Всё, что не является непустым JSON-массивом, превращается в "{}".
 *
 * @param mixed $raw
 *
 * @return string
 */
function report_base_normalize($raw) {

	if ( !is_string( $raw ) ) {
		return '{}';
	}

	$raw = trim( $raw );

	if ( $raw === '' ) {
		return '{}';
	}

	$decoded = json_decode( $raw, true );

	if ( !is_array( $decoded ) || $decoded === [] ) {
		return '{}';
	}

	$json = json_encode( $decoded, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

	return is_string( $json ) ? $json : '{}';

}

/**
 * Записывает в кэш только валидный JSON.
 *
 * @param string $cash
 * @param string $json
 *
 * @return bool
 */
function report_base_store($cash, $json) {

	if ( !is_string( $json ) || json_decode( $json, true ) === NULL ) {
		return false;
	}

	return @file_put_contents( $cash, $json, LOCK_EX ) !== false;

}

/**
 * Возвращает безопасный JSON каталога отчетов: из кэша, а при необходимости — из источника.
 *
 * @param string        $cash  путь к файлу кэша
 * @param string        $url   адрес reportDB.json
 * @param callable|null $fetch загрузчик (для тестов)
 *
 * @return string валидный JSON, минимум "{}"
 */
function report_base_load($cash, $url, $fetch = NULL) {

	$now   = time();
	$raw   = is_file( $cash ) ? (string)@file_get_contents( $cash ) : '';
	$json  = report_base_normalize( $raw );
	$full  = ( $json !== '{}' );                       // в кэше реальный каталог
	$stub  = ( !$full && trim( $raw ) === '{}' );      // в кэше наша же заглушка
	$mtime = is_file( $cash ) ? (int)@filemtime( $cash ) : 0;

	// годный кэш ещё не просрочен
	if ( $mtime > 0 && ( $full || $stub ) ) {

		$ttl = $full ? REPORT_BASE_TTL : REPORT_BASE_TTL_EMPTY;

		if ( $now - $mtime < $ttl ) {
			return $json;
		}

	}

	$fresh = '{}';

	try {

		$fetch = ( $fetch === NULL ) ? 'report_base_fetch' : $fetch;
		$fresh = report_base_normalize( (string)$fetch( $url ) );

	}
	catch ( Throwable $e ) {
		$fresh = '{}';
	}

	// источник отдал каталог
	if ( $fresh !== '{}' ) {

		report_base_store( $cash, $fresh );

		return $fresh;

	}

	// источник недоступен: ранее валидный каталог оставляем как есть
	if ( $full ) {
		return $json;
	}

	// в кэше мусор/пустота — лечим заглушкой, чтобы не дёргать сеть на каждый рендер
	report_base_store( $cash, '{}' );

	return '{}';

}
