<?php
/* ============================ */
/*         SalesMan CRM         */
/* ============================ */
/* (C) 2026 Vladislav Andreev   */
/*       Salesman Project       */
/*        www.isaler.ru         */
/*        ver. 2026.x           */
/* ============================ */

namespace Salesman;

/**
 * Нормализация значений для поиска дублей.
 *
 * Телефон: только цифры, российский префикс 7/8 у 11-значного номера
 * отбрасывается, добавочный номер сохраняется отдельным ключом после #.
 * Email: нижний регистр и без пробелов; + и - в адресе значимы и сохраняются.
 */
final class DoubleMatcher {

	public static function phone($value): string {

		$value = trim((string)$value);
		if ($value === '') {
			return '';
		}

		$ext  = '';
		$base = $value;

		// «(доб. 336)», «доб.336», «добавочный 336», «ext 336», «#336»
		if (preg_match('/^(.*?)[\s(]*(?:доб\.?|добавочн\w*|доп\.?|ext\.?|extension|#)\s*[:.]?\s*(\d+)\s*\)?\s*$/iu', $value, $m)) {
			$base = $m[1];
			$ext  = ltrim(preg_replace('/\D+/', '', $m[2]), '0');
		}

		$digits = preg_replace('/\D+/', '', $base);
		if ($digits === '') {
			return '';
		}

		if (strlen($digits) === 11 && ($digits[0] === '7' || $digits[0] === '8')) {
			$digits = substr($digits, 1);
		}

		return $digits . ($ext !== '' ? '#'.$ext : '');

	}

	/** Только цифровая часть ключа, без добавочного номера. */
	public static function phoneDigits(string $key): string {

		$pos = strpos($key, '#');
		return $pos === false ? $key : substr($key, 0, $pos);

	}

	public static function email($value): string {

		return strtolower(str_replace(' ', '', trim((string)$value)));

	}

}
