<?php
/* ============================ */
/*         SalesMan CRM         */
/* ============================ */
/* (C) 2026 SalesMan Project    */
/*        www.isaler.ru         */
/* ============================ */

namespace Salesman;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Анкеты профиля контрагента.
 *
 * Поля новой анкеты продолжают храниться в profile_cat, а значения — в profile:
 * id поля остаётся тем же, поэтому сохранённые представления поиска
 * (profile--<profile_cat.id>) и экспорт продолжают работать без миграции данных.
 * Принадлежность поля анкете хранится в profile_cat.ida, список анкет —
 * в profile_anketa_list.types (CSV допустимых типов clientcat.type).
 */
#[AllowDynamicProperties]
class ProfileAnketa {

	public $rootpath;
	public $identity, $iduser1, $sqlname, $db;
	private $schemaReady = false;

	public function __construct() {

		$this->rootpath = dirname(__DIR__, 2);

		require_once $this->rootpath.'/inc/config.php';
		require_once $this->rootpath.'/inc/dbconnector.php';
		require_once $this->rootpath.'/inc/func.php';

		$this->identity = (int)($GLOBALS['identity'] ?? 0);
		$this->iduser1  = (int)($GLOBALS['iduser1'] ?? 0);
		$this->sqlname  = (string)$GLOBALS['sqlname'];
		$this->db       = $GLOBALS['db'];

	}

	/**
	 * Типы записей контрагента и их подписи.
	 */
	public static function types(): array {

		return [
			'client'     => 'Клиент. Юр.лицо',
			'person'     => 'Клиент. Физ.лицо',
			'contractor' => 'Поставщик',
			'partner'    => 'Партнер',
			'concurent'  => 'Конкурент',
		];

	}

	/**
	 * Оставляет только известные типы, в каноническом порядке и без дублей.
	 *
	 * @throws InvalidArgumentException если не передан ни один допустимый тип
	 */
	public static function normalizeTypes($types): array {

		if (is_string($types)) {
			$types = preg_split('/[\s,;]+/u', $types, -1, PREG_SPLIT_NO_EMPTY);
		}
		if (!is_array($types)) {
			$types = [];
		}

		$types = array_map(static fn($v) => trim((string)$v), $types);
		$types = array_intersect(array_keys(self::types()), $types);

		if (!$types) {
			throw new InvalidArgumentException('Укажите хотя бы один тип контрагента');
		}

		return array_values($types);

	}

	/**
	 * Варианты выбора из многострочного/точечно-запятым текста -> массив.
	 */
	public static function normalizeVariants($value): array {

		if (is_array($value)) {
			$value = implode("\n", $value);
		}

		$value = str_replace(['\\r\\n', '\\n', '\\r', "\r\n", "\r"], "\n", (string)$value);
		$parts = preg_split('/[\n;]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
		$out   = [];

		foreach ($parts as $part) {
			$part = trim($part);
			if ($part !== '' && !in_array($part, $out, true)) {
				$out[] = $part;
			}
		}

		return $out;

	}

	/**
	 * Ленивая идемпотентная миграция схемы профиля.
	 *
	 * Старые поля (ida=0) привязываются к «Основной профиль» со всеми пятью типами.
	 */
	public function ensureSchema(): void {

		if ($this->schemaReady) {
			return;
		}

		$sqlname  = $this->sqlname;
		$db       = $this->db;
		$listName = $sqlname.'profile_anketa_list';

		$hasTable = $db->getOne('SHOW TABLES LIKE ?s', $listName);

		if (!$hasTable) {
			$db->query("CREATE TABLE IF NOT EXISTS `{$listName}` (
				`id` INT(11) NOT NULL AUTO_INCREMENT,
				`title` VARCHAR(255) NOT NULL DEFAULT '',
				`content` TEXT NULL,
				`types` VARCHAR(255) NOT NULL DEFAULT '',
				`iduser` INT(11) NOT NULL DEFAULT 0,
				`datum` DATETIME NULL,
				`datum_edit` DATETIME NULL,
				`identity` INT(11) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `identity` (`identity`)
			) ENGINE=InnoDB");
		}

		$hasIda = $db->getOne("SHOW COLUMNS FROM `{$sqlname}profile_cat` LIKE ?s", 'ida');

		if (!$hasIda) {
			$db->query("ALTER TABLE `{$sqlname}profile_cat` ADD COLUMN `ida` INT(11) NOT NULL DEFAULT 0 AFTER `id`");
		}

		// Старые поля могли остаться без анкеты после ручного импорта/сбоя.
		$legacy = $db->getAll("SELECT DISTINCT identity FROM `{$sqlname}profile_cat` WHERE ida = 0");

		foreach ($legacy as $row) {

			$owner = (int)$row['identity'];
			$ida   = (int)$db->getOne("SELECT id FROM `{$listName}` WHERE identity = ?i ORDER BY id LIMIT 1", $owner);

			if ($ida <= 0) {

				$now = date('Y-m-d H:i:s');
				$db->query("INSERT INTO `{$listName}` SET ?u", [
					'title'      => 'Основной профиль',
					'content'    => '',
					'types'      => implode(',', array_keys(self::types())),
					'iduser'     => 0,
					'datum'      => $now,
					'datum_edit' => $now,
					'identity'   => $owner,
				]);
				$ida = (int)$db->insertId();

			}

			$db->query("UPDATE `{$sqlname}profile_cat` SET ida = ?i WHERE identity = ?i AND ida = 0", $ida, $owner);

		}

		$this->schemaReady = true;

	}

	/**
	 * Анкеты текущей организации. При передаче типа — только доступные этому типу.
	 */
	public function listAnketas(?string $type = null): array {

		$this->ensureSchema();

		$sqlname = $this->sqlname;
		$rows    = $this->db->getAll("SELECT * FROM `{$sqlname}profile_anketa_list` WHERE identity = ?i ORDER BY id", $this->identity);
		$out     = [];

		foreach ($rows as $row) {
			$row['id']    = (int)$row['id'];
			$row['types'] = array_values(array_filter(array_map('trim', explode(',', (string)$row['types']))));
			if ($type === null || in_array($type, $row['types'], true)) {
				$out[] = $row;
			}
		}

		return $out;

	}

	public function getAnketa(int $id): ?array {

		$this->ensureSchema();

		$sqlname = $this->sqlname;
		$row     = $this->db->getRow("SELECT * FROM `{$sqlname}profile_anketa_list` WHERE id = ?i AND identity = ?i", $id, $this->identity);

		if (!$row) {
			return null;
		}

		$row['id']    = (int)$row['id'];
		$row['types'] = array_values(array_filter(array_map('trim', explode(',', (string)$row['types']))));

		return $row;

	}

	/**
	 * Создать/изменить анкету. Возвращает id анкеты.
	 *
	 * @throws InvalidArgumentException
	 */
	public function saveAnketa(array $data): int {

		$this->ensureSchema();

		$sqlname = $this->sqlname;
		$id      = (int)($data['id'] ?? 0);
		$title   = trim((string)($data['title'] ?? ''));
		$content = (string)($data['content'] ?? '');

		if ($title === '') {
			throw new InvalidArgumentException('Укажите название анкеты');
		}

		$types = self::normalizeTypes($data['types'] ?? []);
		$types = implode(',', $types);

		if ($id > 0) {

			if (!$this->getAnketa($id)) {
				throw new InvalidArgumentException('Анкета не найдена');
			}

			$this->db->query("UPDATE `{$sqlname}profile_anketa_list` SET ?u WHERE id = ?i AND identity = ?i", [
				'title'      => $title,
				'content'    => $content,
				'types'      => $types,
				'datum_edit' => date('Y-m-d H:i:s'),
			], $id, $this->identity);

			return $id;

		}

		$now = date('Y-m-d H:i:s');
		$this->db->query("INSERT INTO `{$sqlname}profile_anketa_list` SET ?u", [
			'title'      => $title,
			'content'    => $content,
			'types'      => $types,
			'iduser'     => $this->iduser1,
			'datum'      => $now,
			'datum_edit' => $now,
			'identity'   => $this->identity,
		]);

		return (int)$this->db->insertId();

	}

	/**
	 * Создать независимую копию анкеты со всеми полями.
	 *
	 * Копируются описание, типы, состав и настройки полей. Заполненные
	 * значения контрагентов не переносятся: копия — новый пустой шаблон.
	 *
	 * @throws InvalidArgumentException
	 */
	public function cloneAnketa(int $id): int {

		$this->ensureSchema();

		$source = $this->getAnketa($id);
		if (!$source) {
			throw new InvalidArgumentException('Анкета не найдена');
		}

		$sqlname = $this->sqlname;
		$fields  = $this->getFields($id);
		$suffix  = ' (копия)';
		$title   = trim((string)$source['title']);

		if ($title === '') {
			$title = 'Анкета';
		}
		$maxTitle = 255 - mb_strlen($suffix, 'UTF-8');
		if (mb_strlen($title, 'UTF-8') > $maxTitle) {
			$title = rtrim(mb_substr($title, 0, $maxTitle, 'UTF-8'));
		}
		$title .= $suffix;

		$now = date('Y-m-d H:i:s');
		$this->db->query("INSERT INTO `{$sqlname}profile_anketa_list` SET ?u", [
			'title'      => $title,
			'content'    => (string)$source['content'],
			'types'      => implode(',', $source['types']),
			'iduser'     => $this->iduser1,
			'datum'      => $now,
			'datum_edit' => $now,
			'identity'   => $this->identity,
		]);

		$newId = (int)$this->db->insertId();
		if ($newId <= 0) {
			throw new RuntimeException('Не удалось создать копию анкеты');
		}

		try {

			foreach ($fields as $field) {

				$this->db->query("INSERT INTO `{$sqlname}profile_cat` SET ?u", [
					'ida'      => $newId,
					'name'     => (string)$field['name'],
					'tip'      => (string)$field['tip'],
					'value'    => (string)$field['value'],
					'ord'      => (int)$field['ord'],
					'pole'     => '',
					'pwidth'   => (int)$field['pwidth'],
					'identity' => $this->identity,
				]);

				$newFieldId = (int)$this->db->insertId();
				if ($newFieldId <= 0) {
					throw new RuntimeException('Не удалось скопировать поле анкеты');
				}

				$this->db->query("UPDATE `{$sqlname}profile_cat` SET pole = ?s WHERE id = ?i AND identity = ?i", 'pole'.$newFieldId, $newFieldId, $this->identity);

			}

		}
		catch (Throwable $e) {

			try {
				$this->deleteAnketa($newId);
			}
			catch (Throwable $ignored) {
			}
			throw $e;

		}

		return $newId;

	}

	/**
	 * Удаляет анкету вместе с её полями и значениями в карточках.
	 */
	public function deleteAnketa(int $id): bool {

		$this->ensureSchema();

		if (!$this->getAnketa($id)) {
			return false;
		}

		$sqlname  = $this->sqlname;
		$fieldIds = $this->db->getAll("SELECT id FROM `{$sqlname}profile_cat` WHERE ida = ?i AND identity = ?i", $id, $this->identity);

		foreach ($fieldIds as $field) {
			$this->db->query("DELETE FROM `{$sqlname}profile` WHERE id = ?i AND identity = ?i", (int)$field['id'], $this->identity);
		}

		$this->db->query("DELETE FROM `{$sqlname}profile_cat` WHERE ida = ?i AND identity = ?i", $id, $this->identity);
		$this->db->query("DELETE FROM `{$sqlname}profile_anketa_list` WHERE id = ?i AND identity = ?i", $id, $this->identity);

		return true;

	}

	private function decorateField(array $row): array {

		foreach (['id', 'ida', 'pwidth', 'ord'] as $numeric) {
			$row[$numeric] = (int)$row[$numeric];
		}

		$row['variants'] = in_array($row['tip'], ['select', 'checkbox', 'radio'], true) ? self::normalizeVariants($row['value']) : [];

		return $row;

	}

	/** Поля анкеты в порядке ord. */
	public function getFields(int $ida): array {

		$this->ensureSchema();

		$sqlname = $this->sqlname;
		$rows    = $this->db->getAll("SELECT * FROM `{$sqlname}profile_cat` WHERE ida = ?i AND identity = ?i ORDER BY ord ASC, id ASC", $ida, $this->identity);

		return array_map(fn($row) => $this->decorateField($row), $rows);

	}

	/**
	 * Незаполняемые поля анкет, доступных указанному типу записи.
	 *
	 * Возвращает поля в порядке анкет и их ord; у каждого поля есть
	 * anketa_id и anketa_title для подписи в редакторе представлений поиска.
	 */
	public function fieldsForType(string $type): array {

		if (!array_key_exists($type, self::types())) {
			return [];
		}

		$out = [];

		foreach ($this->listAnketas($type) as $anketa) {
			foreach ($this->getFields((int)$anketa['id']) as $field) {
				if ($field['tip'] === 'divider') {
					continue;
				}
				$field['anketa_id']    = (int)$anketa['id'];
				$field['anketa_title'] = (string)$anketa['title'];
				$out[] = $field;
			}
		}

		return $out;

	}

	public function getField(int $id): ?array {

		$this->ensureSchema();

		$sqlname = $this->sqlname;
		$row     = $this->db->getRow("SELECT * FROM `{$sqlname}profile_cat` WHERE id = ?i AND identity = ?i", $id, $this->identity);

		return $row ? $this->decorateField($row) : null;

	}

	public static function fieldTypes(): array {

		return [
			'input'    => 'Поле ввода',
			'text'     => 'Поле текста',
			'select'   => 'Варианты (меню)',
			'checkbox' => 'Варианты (выбор нескольких)',
			'radio'    => 'Варианты (выбор одного)',
			'divider'  => 'Разделитель',
		];

	}

	/**
	 * HTML-контрол поля анкеты. Общий рендерер для формы карточки
	 * и примера «Вид в форме» при настройке анкеты в админке.
	 */
	public static function fieldControl(array $field, string $value = '', string $name = ''): string {

		$tip     = (string)($field['tip'] ?? 'input');
		$fieldId = (int)($field['id'] ?? 0);
		$name    = $name !== '' ? $name : 'values['.$fieldId.']';
		$value   = (string)$value;

		$esc = static fn($part): string => htmlspecialchars((string)$part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

		$variants = (isset($field['variants']) && is_array($field['variants']))
			? $field['variants']
			: self::normalizeVariants($field['value'] ?? '');

		if ($tip === 'divider') {
			return '<div class="divider mt15 mb15">'.$esc($field['name'] ?? '').'</div>';
		}

		if ($tip === 'input') {
			return '<INPUT type="text" name="'.$esc($name).'" value="'.$esc($value).'" maxlength="255" class="wp100">';
		}

		if ($tip === 'text') {
			return '<TEXTAREA name="'.$esc($name).'" rows="3" class="wp100">'.$esc($value).'</TEXTAREA>';
		}

		if ($tip === 'select') {

			$html = '<SELECT name="'.$esc($name).'" class="wp100">';
			$html .= '<OPTION value="">--выбор--</OPTION>';

			foreach ($variants as $variant) {
				$html .= '<OPTION value="'.$esc($variant).'"'.($value === (string)$variant ? ' selected' : '').'>'.$esc($variant).'</OPTION>';
			}

			return $html.'</SELECT>';

		}

		if ($tip === 'checkbox') {

			$selected = $value === '' ? [] : explode(';', $value);
			$html = '<div class="flex-container box--child">';

			foreach ($variants as $variant) {
				$html .= '<div class="flex-string checkbox flx-basis-201 inline viewdiv mb5 mr10 inset bgwhite"><label><input type="checkbox" name="'.$esc($name).'[]" value="'.$esc($variant).'"'.(in_array($variant, $selected, true) ? ' checked' : '').'><span class="custom-checkbox"><i class="icon-ok"></i></span><span class="pl10 text-wrap">'.$esc($variant).'</span></label></div>';
			}

			return $html.'</div>';

		}

		if ($tip === 'radio') {

			$html = '<div class="flex-container box--child">';

			foreach ($variants as $variant) {
				$html .= '<div class="flex-string radio flx-basis-201 inline viewdiv mb5 mr10 inset bgwhite"><label><input type="radio" name="'.$esc($name).'" value="'.$esc($variant).'"'.($value === (string)$variant ? ' checked' : '').'><span class="custom-radio"><i class="icon-radio-check"></i></span><span class="title pl10 text-wrap">'.$esc($variant).'</span></label></div>';
			}

			return $html.'</div>';

		}

		return '';

	}

	/**
	 * Создать/изменить поле анкеты. Возвращает id поля (он же profile_cat.id).
	 *
	 * @throws InvalidArgumentException
	 */
	public function saveField(array $data): int {

		$this->ensureSchema();

		$sqlname = $this->sqlname;
		$id      = (int)($data['id'] ?? 0);
		$ida     = (int)($data['ida'] ?? 0);
		$name    = trim((string)($data['name'] ?? ''));
		$tip     = (string)($data['tip'] ?? 'input');
		$pwidth  = (int)($data['pwidth'] ?? 50);

		if ($ida <= 0 || !$this->getAnketa($ida)) {
			throw new InvalidArgumentException('Анкета не найдена');
		}

		if ($name === '') {
			throw new InvalidArgumentException('Укажите название поля');
		}

		if (!array_key_exists($tip, self::fieldTypes())) {
			throw new InvalidArgumentException('Неизвестный тип поля');
		}

		if ($tip === 'divider') {
			$pwidth = 100;
		}
		else {
			$pwidth = max(10, min(100, $pwidth));
		}

		$value = '';
		if (in_array($tip, ['select', 'checkbox', 'radio'], true)) {
			$value = implode(';', self::normalizeVariants($data['value'] ?? ''));
		}

		if ($id > 0) {

			$field = $this->getField($id);
			if (!$field || (int)$field['ida'] !== $ida) {
				throw new InvalidArgumentException('Поле не принадлежит этой анкете');
			}

			$this->db->query("UPDATE `{$sqlname}profile_cat` SET ?u WHERE id = ?i AND ida = ?i AND identity = ?i", [
				'name'   => $name,
				'tip'    => $tip,
				'value'  => $value,
				'pwidth' => $pwidth,
			], $id, $ida, $this->identity);

			return $id;

		}

		$ord = (int)$this->db->getOne("SELECT COALESCE(MAX(ord), 0) + 1 FROM `{$sqlname}profile_cat` WHERE ida = ?i AND identity = ?i", $ida, $this->identity);

		$this->db->query("INSERT INTO `{$sqlname}profile_cat` SET ?u", [
			'ida'      => $ida,
			'name'     => $name,
			'tip'      => $tip,
			'value'    => $value,
			'ord'      => $ord,
			'pole'     => '',
			'pwidth'   => $pwidth,
			'identity' => $this->identity,
		]);

		$id = (int)$this->db->insertId();
		$this->db->query("UPDATE `{$sqlname}profile_cat` SET pole = ?s WHERE id = ?i AND identity = ?i", 'pole'.$id, $id, $this->identity);

		return $id;

	}

	public function deleteField(int $id): bool {

		$this->ensureSchema();

		if (!$this->getField($id)) {
			return false;
		}

		$sqlname = $this->sqlname;
		$this->db->query("DELETE FROM `{$sqlname}profile` WHERE id = ?i AND identity = ?i", $id, $this->identity);
		$this->db->query("DELETE FROM `{$sqlname}profile_cat` WHERE id = ?i AND identity = ?i", $id, $this->identity);

		return true;

	}

	/**
	 * Новый порядок полей анкеты. Чужие id игнорируются.
	 */
	public function reorderFields(int $ida, array $order): bool {

		$allowed = array_map('intval', array_column($this->getFields($ida), 'id'));

		if (!$this->getAnketa($ida)) {
			return false;
		}

		$ordered = [];
		foreach ($order as $id) {
			$id = (int)$id;
			if (in_array($id, $allowed, true) && !in_array($id, $ordered, true)) {
				$ordered[] = $id;
			}
		}
		foreach ($allowed as $id) {
			if (!in_array($id, $ordered, true)) {
				$ordered[] = $id;
			}
		}

		$sqlname = $this->sqlname;
		foreach ($ordered as $i => $id) {
			$this->db->query("UPDATE `{$sqlname}profile_cat` SET ord = ?i WHERE id = ?i AND ida = ?i AND identity = ?i", $i, $id, $ida, $this->identity);
		}

		return true;

	}

	/** Тип записи контрагента из clientcat.type; пустая строка, если запись не найдена. */
	public function clientType(int $clid): string {

		$sqlname = $this->sqlname;

		return (string)$this->db->getOne("SELECT type FROM `{$sqlname}clientcat` WHERE clid = ?i AND identity = ?i", $clid, $this->identity);

	}

	/** Анкеты, привязанные к типу данного контрагента. */
	public function anketasForClient(int $clid): array {

		$type = $this->clientType($clid);

		if ($type === '') {
			return [];
		}

		return $this->listAnketas($type);

	}

	/** Значение поля профиля у клиента (последнее, если в базе дубль). */
	public function fieldValue(int $clid, int $fieldId): string {

		$sqlname = $this->sqlname;

		return (string)$this->db->getOne("SELECT value FROM `{$sqlname}profile` WHERE id = ?i AND clid = ?i AND identity = ?i ORDER BY pfid DESC LIMIT 1", $fieldId, $clid, $this->identity);

	}

	/** Заполнена ли анкета: есть хотя бы одно непустое непустое значение её поля. */
	public function isAnketaFilled(int $clid, int $ida): bool {

		$sqlname = $this->sqlname;
		$count   = (int)$this->db->getOne("SELECT COUNT(*) FROM `{$sqlname}profile` p INNER JOIN `{$sqlname}profile_cat` pc ON pc.id = p.id
			WHERE p.clid = ?i AND p.identity = ?i AND pc.identity = ?i AND pc.ida = ?i AND pc.tip <> 'divider'
			AND p.value IS NOT NULL AND p.value <> ''", $clid, $this->identity, $this->identity, $ida);

		return $count > 0;

	}

	/** Заполненные анкеты, доступные типу контрагента. */
	public function filledAnketas(int $clid): array {

		$out = [];
		foreach ($this->anketasForClient($clid) as $anketa) {
			if ($this->isAnketaFilled($clid, (int)$anketa['id'])) {
				$out[] = $anketa;
			}
		}

		return $out;

	}

	/**
	 * Допустимо ли поле для данного клиента (поле входит в анкету его типа).
	 */
	public function fieldAllowedForClient(int $clid, int $fieldId): bool {

		$field = $this->getField($fieldId);
		if (!$field) {
			return false;
		}

		$anketa = $this->getAnketa((int)$field['ida']);
		$type   = $this->clientType($clid);

		return $anketa && $type !== '' && in_array($type, $anketa['types'], true);

	}

	/**
	 * Привести значение к тому, что разрешено типом поля; варианты выбора фильтруются.
	 */
	private function cleanValue(array $field, $raw): string {

		$tip = $field['tip'];

		if ($tip === 'divider') {
			return '';
		}

		if ($tip === 'checkbox') {

			$chosen = is_array($raw) ? $raw : explode(';', (string)$raw);
			$chosen = array_map(static fn($v) => trim((string)$v), $chosen);
			$out    = [];
			foreach ($field['variants'] as $variant) {
				if (in_array($variant, $chosen, true)) {
					$out[] = $variant;
				}
			}

			return implode(';', $out);

		}

		if (is_array($raw)) {
			$raw = reset($raw);
		}
		$value = trim((string)$raw);

		if (in_array($tip, ['select', 'radio'], true)) {
			return in_array($value, $field['variants'], true) ? $value : '';
		}

		if (function_exists('mb_substr')) {
			return mb_substr($value, 0, 255, 'UTF-8');
		}

		return substr($value, 0, 255);

	}

	/**
	 * Сохранить значения анкеты клиента. Ключи массива $values — id полей.
	 * Пустое значение удаляет строку значения; поля вне анкеты игнорируются.
	 *
	 * @return int количество непустых сохранённых значений
	 * @throws InvalidArgumentException если анкета не подходит типу клиента
	 */
	public function saveClient(int $clid, int $ida, array $values): int {

		$this->ensureSchema();

		$type   = $this->clientType($clid);
		$anketa = $this->getAnketa($ida);

		if ($type === '' || !$anketa) {
			throw new InvalidArgumentException('Контрагент или анкета не найдены');
		}

		if (!in_array($type, $anketa['types'], true)) {
			throw new InvalidArgumentException('Анкета не предназначена для этого типа контрагента');
		}

		$sqlname = $this->sqlname;
		$saved   = 0;

		foreach ($this->getFields($ida) as $field) {

			if ($field['tip'] === 'divider') {
				continue;
			}

			$fid = (int)$field['id'];
			$raw = array_key_exists($fid, $values) ? $values[$fid] : ($values[$field['pole']] ?? '');
			$value = $this->cleanValue($field, $raw);

			if ($value === '') {
				$this->db->query("DELETE FROM `{$sqlname}profile` WHERE id = ?i AND clid = ?i AND identity = ?i", $fid, $clid, $this->identity);
				continue;
			}

			$pfid = (int)$this->db->getOne("SELECT pfid FROM `{$sqlname}profile` WHERE id = ?i AND clid = ?i AND identity = ?i ORDER BY pfid LIMIT 1", $fid, $clid, $this->identity);

			if ($pfid > 0) {
				$this->db->query("UPDATE `{$sqlname}profile` SET value = ?s WHERE id = ?i AND clid = ?i AND identity = ?i", $value, $fid, $clid, $this->identity);
			}
			else {
				$this->db->query("INSERT INTO `{$sqlname}profile` SET ?u", [
					'id'       => $fid,
					'clid'     => $clid,
					'value'    => $value,
					'identity' => $this->identity,
				]);
			}

			$saved++;

		}

		return $saved;

	}

	/** Очистить одно поле профиля у клиента (с проверкой типа его анкеты). */
	public function clearValue(int $clid, int $fieldId): bool {

		if (!$this->fieldAllowedForClient($clid, $fieldId)) {
			return false;
		}

		$sqlname = $this->sqlname;
		$this->db->query("DELETE FROM `{$sqlname}profile` WHERE id = ?i AND clid = ?i AND identity = ?i", $fieldId, $clid, $this->identity);

		return true;

	}

}
