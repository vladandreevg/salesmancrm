<?php
/* ============================ */
/*         SalesMan CRM         */
/* ============================ */
/* (C) 2016-2026 SalesMan       */
/*        www.isaler.ru         */
/* ============================ */

use Salesman\ProfileAnketa;

error_reporting(E_ERROR);
header("Pragma: no-cache");

$rootpath = dirname(__DIR__, 2);

include $rootpath."/inc/config.php";
include $rootpath."/inc/dbconnector.php";
include $rootpath."/inc/auth.php";
include $rootpath."/inc/func.php";
include $rootpath."/inc/settings.php";

// Доступ только для администратора
if ($isadmin != 'on' && $tipuser != 'Администратор') {
	print 'Доступ запрещен';
	exit();
}

$thisfile = basename(__FILE__);
$action   = untag((string)($_REQUEST['action'] ?? ''));
$id       = (int)($_REQUEST['id'] ?? 0);
$ida      = (int)($_REQUEST['ida'] ?? 0);

$anketa  = new ProfileAnketa();
$anketa -> ensureSchema();

$types      = ProfileAnketa::types();
$fieldTypes = ProfileAnketa::fieldTypes();

$e = static function ($value): string {
	return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$respond = static function (array $data, int $code = 200): void {
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	print json_encode($data, JSON_UNESCAPED_UNICODE);
	exit();
};

// Высота прокручиваемой области модального окна: считаем от фактической высоты
// диалога и его элементов вне #formtabs, чтобы шапка и кнопки всегда помещались.
$profileDialogFitJs = <<<'JS'
(function () {

	var $tabs = $('#dialog #formtabs').first();
	if (!$tabs.length) return;

	function fit() {
		var $dialog = $('#dialog');
		var available = $('#dialog_container').actual('height') * 0.9;

		$tabs.css('max-height', 'none');
		var other = $dialog.actual('outerHeight') - $tabs.actual('outerHeight');
		$tabs.css('max-height', Math.max(120, Math.floor(available - other)) + 'px');
	}

	fit();

	$(window).off('resize.profileAnketaDialog').on('resize.profileAnketaDialog', function () {
		if (!document.documentElement.contains($tabs[0])) {
			$(window).off('resize.profileAnketaDialog');
			return;
		}
		fit();
		$('#dialog').center();
	});

})();
JS;

if (!in_array($action, ['', 'list', 'list.item', 'edit', 'fields', 'field.edit'], true)
	&& ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	http_response_code(405);
	print 'Метод не поддерживается';
	exit();
}

/**
 * Сохранить анкету.
 */
if ($action == 'save') {

	try {

		$ida = $anketa -> saveAnketa([
			'id'      => $id,
			'title'   => (string)($_POST['title'] ?? ''),
			'content' => (string)($_POST['content'] ?? ''),
			'types'   => $_POST['types'] ?? [],
		]);

		$respond(['result' => 'ok', 'id' => $ida]);

	}
	catch (InvalidArgumentException $ex) {
		$respond(['result' => 'error', 'message' => $ex -> getMessage()], 422);
	}

}

/**
 * Удалить анкету.
 */
if ($action == 'delete') {

	$ok = $anketa -> deleteAnketa($id);

	if (!$ok) {
		$respond(['result' => 'error', 'message' => 'Анкета не найдена'], 404);
	}

	$respond(['result' => 'ok']);

}

/**
 * Клонировать анкету со всеми полями (структура без значений карточек).
 */
if ($action == 'clone') {

	try {

		$newId = $anketa -> cloneAnketa($id);

		$respond(['result' => 'ok', 'id' => $newId]);

	}
	catch (InvalidArgumentException $ex) {
		$respond(['result' => 'error', 'message' => $ex -> getMessage()], 404);
	}
	catch (Throwable $ex) {
		$respond(['result' => 'error', 'message' => 'Не удалось клонировать анкету'], 500);
	}

}

/**
 * Сохранить поле анкеты.
 */
if ($action == 'field.save') {

	try {

		$fieldId = $anketa -> saveField([
			'id'     => $id,
			'ida'    => $ida,
			'name'   => (string)($_POST['name'] ?? ''),
			'tip'    => (string)($_POST['tip'] ?? 'input'),
			'value'  => (string)($_POST['value'] ?? ''),
			'pwidth' => (int)($_POST['pwidth'] ?? 50),
		]);

		$respond(['result' => 'ok', 'id' => $fieldId, 'ida' => $ida]);

	}
	catch (InvalidArgumentException $ex) {
		$respond(['result' => 'error', 'message' => $ex -> getMessage()], 422);
	}

}

/**
 * Удалить поле анкеты.
 */
if ($action == 'field.delete') {

	$field = $anketa -> getField($id);

	if (!$field || (int)$field['ida'] !== $ida) {
		$respond(['result' => 'error', 'message' => 'Поле не найдено'], 404);
	}

	$anketa -> deleteField($id);

	$respond(['result' => 'ok']);

}

/**
 * Изменить порядок полей анкеты.
 */
if ($action == 'field.order') {

	$order = $_POST['table-'.$ida] ?? [];
	$anketa -> reorderFields($ida, is_array($order) ? $order : []);

	$respond(['result' => 'ok']);

}

if ($action == 'edit') {

	$item = $id > 0 ? $anketa -> getAnketa($id) : null;

	if ($id > 0 && !$item) {
		print 'Анкета не найдена';
		exit();
	}

	$title   = $item['title'] ?? '';
	$content = $item['content'] ?? '';
	$checked = $item['types'] ?? [];

	?>
	<DIV class="zagolovok"><B><?= $id > 0 ? 'Изменить анкету' : 'Новая анкета профиля' ?></B></DIV>

	<FORM action="/content/admin/<?= $e($thisfile) ?>" method="post" name="anketaForm" id="anketaForm">
		<INPUT type="hidden" name="action" id="action" value="save">
		<INPUT type="hidden" name="id" id="id" value="<?= $id ?>">

		<div id="formtabs" class="box--child" style="overflow-x: hidden; overflow-y: auto">

			<div class="flex-container box--child mt20">
				<div class="flex-string wp15 right-text fs-12 pt7 gray2">Название:</div>
				<div class="flex-string wp85 pl10">
					<INPUT name="title" type="text" id="title" class="required wp97" maxlength="255" value="<?= $e($title) ?>">
				</div>
			</div>

			<div class="flex-container box--child mt20">
				<div class="flex-string wp15 right-text fs-12 pt7 gray2">Тип записи:</div>
				<div class="flex-string wp85 pl10">
					<?php foreach ($types as $typeKey => $typeName) { ?>
						<div class="block">
							<label>
								<input type="checkbox" name="types[]" value="<?= $e($typeKey) ?>" <?= in_array($typeKey, $checked, true) ? 'checked' : '' ?>>
								&nbsp;<?= $e($typeName) ?>
							</label>
						</div>
					<?php } ?>
					<div class="smalltxt gray mt5">Анкета будет доступна в карточках контрагентов выбранных типов.</div>
				</div>
			</div>

			<div class="flex-container box--child mt20">
				<div class="flex-string wp15 right-text fs-12 pt7 gray2">Описание:</div>
				<div class="flex-string wp85 pl10">
					<textarea name="content" id="content" rows="5" class="wp97" placeholder="Необязательное пояснение для сотрудника"><?= $e($content) ?></textarea>
				</div>
			</div>

		</div>

		<hr>

		<div class="button--pane text-right">
			<A href="javascript:void(0)" id="anketaFormSave" class="button">Сохранить</A>&nbsp;
			<A href="javascript:void(0)" onclick="DClose()" class="button">Отмена</A>
		</div>
	</FORM>

	<script>
		(function () {

			if ($(window).width() > 990) $('#dialog').css('width', '700px');
			else $('#dialog').css('width', '90vw');

			<?= $profileDialogFitJs ?>

			$('#dialog').center();

			$('#anketaFormSave').off('click').on('click', function () {

				var form = $('#anketaForm');
				var title = $.trim(form.find('[name="title"]').val());

				if (!title) {
					alert('Укажите название анкеты');
					return;
				}
				if (!form.find('[name="types[]"]:checked').length) {
					alert('Выберите хотя бы один тип записи');
					return;
				}

				$.ajax({
					url: form.attr('action'),
					method: 'POST',
					data: form.serialize(),
					dataType: 'json'
				}).done(function (data) {

					DClose();
					$('#contentdiv').load('/content/admin/<?= $e($thisfile) ?>?action=list');
					$('#message').fadeTo(1, 1).css('display', 'block').html(data.result === 'ok' ? 'Анкета сохранена' : 'Ошибка');
					setTimeout(function () { $('#message').fadeTo(1000, 0); }, 20000);

				}).fail(function (xhr) {

					var data = xhr.responseJSON || {};
					alert(data.message || 'Не удалось сохранить анкету');

				});

			});

		})();
	</script>
	<?php
	exit();
}

if ($action == 'field.edit') {

	$item = null;

	if ($id > 0) {
		$item = $anketa -> getField($id);
		if (!$item || (int)$item['ida'] !== $ida) {
			print 'Поле не найдено';
			exit();
		}
	}

	$owner = $anketa -> getAnketa($ida);
	if (!$owner) {
		print 'Анкета не найдена';
		exit();
	}

	$name   = $item['name'] ?? '';
	$tip    = $item['tip'] ?? 'input';
	$pwidth = (int)($item['pwidth'] ?? 50);
	$value  = $item['value'] ?? '';
	if (in_array($tip, ['select', 'checkbox', 'radio'], true)) {
		$value = str_replace(';', "\n", (string)$value);
	}

	?>
	<DIV class="zagolovok"><B><?= $id > 0 ? 'Изменить поле' : 'Новое поле анкеты' ?></B><br><span class="smalltxt"><?= $e($owner['title']) ?></span></DIV>

	<FORM action="/content/admin/<?= $e($thisfile) ?>" method="post" name="fieldForm" id="fieldForm">
		<INPUT type="hidden" name="action" id="action" value="field.save">
		<INPUT type="hidden" name="id" id="id" value="<?= $id ?>">
		<INPUT type="hidden" name="ida" id="ida" value="<?= $ida ?>">

		<div id="formtabs" class="box--child" style="overflow-x: hidden; overflow-y: auto">

			<div class="flex-container box--child mt20">
				<div class="flex-string wp15 right-text fs-12 pt7 gray2">Название поля:</div>
				<div class="flex-string wp85 pl10">
					<INPUT name="name" type="text" id="name" class="required wp97" maxlength="255" value="<?= $e($name) ?>">
				</div>
			</div>

			<div class="flex-container box--child mt20">
				<div class="flex-string wp15 right-text fs-12 pt7 gray2">Тип поля:</div>
				<div class="flex-string wp85 pl10">
					<select id="tip" name="tip" class="required wp97">
						<?php foreach ($fieldTypes as $tipKey => $tipName) { ?>
							<option value="<?= $e($tipKey) ?>" <?= $tip === $tipKey ? 'selected' : '' ?>><?= $e($tipName) ?></option>
						<?php } ?>
					</select>
				</div>
			</div>

			<div class="flex-container box--child mt20">
				<div class="flex-string wp15 right-text fs-12 pt7 gray2">Ширина поля:</div>
				<div class="flex-string wp85 pl10">
					<INPUT name="pwidth" type="number" min="10" max="100" step="5" id="pwidth" value="<?= $pwidth ?>" class="w90">&nbsp;%
					<span class="smalltxt gray">Для разделителя всегда 100%</span>
				</div>
			</div>

			<div class="flex-container box--child mt20" id="variantsRow">
				<div class="flex-string wp15 right-text fs-12 pt7 gray2">Варианты выбора:</div>
				<div class="flex-string wp85 pl10">
					<textarea name="value" rows="10" id="value" class="wp97"><?= $e($value) ?></textarea>
					<div class="smalltxt gray">
						Каждый вариант — с новой строки. Заполняется только для типов «Список выбора», «Чекбоксы», «Радиокнопки».
					</div>
				</div>
			</div>

		</div>

		<hr>

		<div class="button--pane text-right">
			<A href="javascript:void(0)" id="fieldFormSave" class="button">Сохранить</A>&nbsp;
			<A href="javascript:void(0)" onclick="DClose()" class="button">Отмена</A>
		</div>
	</FORM>

	<script>
		(function () {

			function syncVariants() {
				var tip = $('#tip').val();
				var show = (tip === 'select' || tip === 'checkbox' || tip === 'radio');
				$('#variantsRow').toggle(show);
				if (tip === 'divider') $('#pwidth').val(100);
			}

			$('#tip').off('change').on('change', syncVariants);
			syncVariants();

			if ($(window).width() > 990) $('#dialog').css('width', '800px');
			else $('#dialog').css('width', '90vw');

			<?= $profileDialogFitJs ?>

			$('#dialog').center();

			$('#fieldFormSave').off('click').on('click', function () {

				var form = $('#fieldForm');
				if (!$.trim(form.find('[name="name"]').val())) {
					alert('Укажите название поля');
					return;
				}

				$.ajax({
					url: form.attr('action'),
					method: 'POST',
					data: form.serialize(),
					dataType: 'json'
				}).done(function (data) {

					DClose();
					$('#contentdiv').load('/content/admin/<?= $e($thisfile) ?>?action=list.item&ida=<?= $ida ?>');
					$('#message').fadeTo(1, 1).css('display', 'block').html(data.result === 'ok' ? 'Поле сохранено' : 'Ошибка');
					setTimeout(function () { $('#message').fadeTo(1000, 0); }, 20000);

				}).fail(function (xhr) {

					var data = xhr.responseJSON || {};
					alert(data.message || 'Не удалось сохранить поле');

				});

			});

		})();
	</script>
	<?php
	exit();
}

if ($action == 'fields' || $action == 'list.item') {

	$owner = $anketa -> getAnketa($ida);

	if (!$owner) {
		print 'Анкета не найдена';
		exit();
	}

	$fields = $anketa -> getFields($ida);
	$tableId = 'table-'.$ida;

	?>

	<div onclick="razdel(hash);" title="К списку" class="blue mt10 hand">
		<i class="icon-left-open"></i> К списку
	</div>

	<h2>&nbsp;Анкета профиля: "<?= $e($owner['title']) ?>"</h2>

	<?php if ((string)$owner['content'] !== '') { ?>
		<div class="gray2 mb20"><?= nl2br($e($owner['content'])) ?></div>
	<?php } ?>

	<div class="mb20 smalltxt">
		<span class="gray">Типы записи:</span>
		<?php foreach ($owner['types'] as $typeKey) { ?>
			<span class="tag gray"><?= $e($types[$typeKey] ?? $typeKey) ?></span>
		<?php } ?>
		&nbsp;&nbsp;
		<a href="javascript:void(0)" onclick="doLoad('/content/admin/<?= $e($thisfile) ?>?action=edit&id=<?= (int)$owner['id'] ?>')" class="blue"><i class="icon-pencil"></i> Параметры анкеты</a>
	</div>

	<div class="smalltxt gray mb10">В колонке «Вид в форме» показано, как поле будет выглядеть при заполнении анкеты в карточке контрагента.</div>

	<DIV class="itable wp100 mb20">

		<TABLE id="<?= $e($tableId) ?>" class="block disable--select table--newface">
			<thead class="hidden">
			<TR class="header_contaner">
				<Th class="w50"><b>Порядок</b></Th>
				<Th class="w350"><b>Поле</b></Th>
				<Th><b>Вид в форме</b></Th>
				<Th class="w100"></Th>
			</TR>
			</thead>
			<tbody class="block wp100">
			<?php if (!$fields) { ?>
				<TR><TD colspan="4" class="text-center gray p20">Полей пока нет. Добавьте первое поле анкеты.</TD></TR>
			<?php } ?>
			<?php foreach ($fields as $field) { ?>
				<TR class="th40" id="<?= (int)$field['id'] ?>">
					<TD class="handle w50 text-center"><span class="clearevents"><?= (int)$field['ord'] ?></span></TD>
					<TD class="w350">
						<div class="pull-aright fs-12">
							<A href="javascript:void(0)" onclick="doLoad('/content/admin/<?= $e($thisfile) ?>?action=field.edit&ida=<?= $ida ?>&id=<?= (int)$field['id'] ?>')" class="gray"><i class="icon-pencil"></i></A>
						</div>
						<div class="fs-12 Bold clearevents"><?= $e($field['name']) ?></div>
						<div class="gray clearevents mt10"><?= $e($fieldTypes[$field['tip']] ?? $field['tip']) ?></div>
						<?php if ($field['variants']) { ?>
							<div class="smalltxt gray clearevents mt10"><?= $e(implode(' · ', $field['variants'])) ?></div>
						<?php } ?>
					</TD>
					<TD>
						<div class="clearevents1 profileAnketaPreview" style="max-height:250px; overflow-y:auto; overflow-x:hidden">
							<?php print ProfileAnketa::fieldControl($field, '', 'preview['.(int)$field['id'].']'); ?>
						</div>
					</TD>
					<TD class="text-center w50">
						<A href="javascript:void(0)" onclick="deleteProfileField(<?= (int)$field['id'] ?>, <?= $ida ?>)" title="Удалить поле"><i class="icon-cancel-circled red"></i></A>
					</TD>
				</TR>
			<?php } ?>
			</tbody>
		</TABLE>

	</DIV>

	<div class="button--group1 box--child" style="position: fixed; bottom: 40px; left: 380px; z-index: 100;">
		<a href="javascript:void(0)" onclick="doLoad('/content/admin/<?= $e($thisfile) ?>?action=field.edit&ida=<?= $ida ?>')" class="button bluebtn box-shadow"><i class="icon-plus-circled"></i> Добавить поле</a>
	</div>

	<div class="space-100"></div>

	<script>
		function deleteProfileField(fieldId, ida) {

			if (!confirm('Удалить поле и все введённые по нему значения?')) return;

			$.post('/content/admin/<?= $e($thisfile) ?>', {action: 'field.delete', id: fieldId, ida: ida}, function () {

				$('#contentdiv').load('/content/admin/<?= $e($thisfile) ?>?action=list.item&ida=' + ida);

			}, 'json').fail(function (xhr) {
				alert((xhr.responseJSON && xhr.responseJSON.message) || 'Не удалось удалить поле');
			});

		}

		$(function () {

			$('#<?= $e($tableId) ?>').tableDnD({
				dragHandle: 'handle',
				onDragClass: 'tableDrag',
				onDrop: function () {

					var str = $('#<?= $e($tableId) ?>').tableDnDSerialize();

					$.post('/content/admin/<?= $e($thisfile) ?>?action=field.order&ida=<?= $ida ?>', str, function (data) {

						if (data && data.result === 'ok') {
							$('#contentdiv').load('/content/admin/<?= $e($thisfile) ?>?action=list.item&ida=<?= $ida ?>');
						}

					}, 'json');

				}
			});

		});
	</script>
	<?php
	exit();
}

if ($action == '' || $action == 'list') {

	$list = $anketa -> listAnketas();

	$fieldCount = [];

	foreach ($list as $item) {
		$fieldCount[(int)$item['id']] = count($anketa -> getFields((int)$item['id']));
	}

	?>
	<h2>&nbsp;Раздел: "Настройки анкет профиля"</h2>

	<div class="box--child mb20 gray">
		Здесь настраиваются анкеты профиля контрагентов. Анкета привязывается к типам записи и состоит из полей профиля.
	</div>

	<TABLE id="table-anketas" class="disable--select top">
		<thead class="hidden-iphone sticked--top">
		<TR class="th35">
			<Th class="w50 text-center"><b>ID</b></Th>
			<Th class="text-center"><b>Название анкеты</b></Th>
			<Th class="text-center"><b>Типы записи</b></Th>
			<Th class="w100 text-center"><b>Полей</b></Th>
			<Th class="w100 text-center"><b></b></Th>
		</TR>
		</thead>
		<tbody>
		<?php if (!$list) { ?>
			<TR><TD colspan="5" class="text-center gray p20">Анкет пока нет. Создайте первую анкету кнопкой «Добавить».</TD></TR>
		<?php } ?>
		<?php foreach ($list as $item) { ?>
			<TR class="th40" id="anketa<?= (int)$item['id'] ?>">
				<TD class="w50 text-center"><?= (int)$item['id'] ?></TD>
				<TD>
					<a href="javascript:void(0)" onclick="profileAnketaOpen(<?= (int)$item['id'] ?>)" class="fs-12 Bold" title="Перейти к конструктору"><?= $e($item['title']) ?></a>
					<?php if ((string)$item['content'] !== '') { ?>
						<div class="gray smalltxt mt5"><?= nl2br($e($item['content'])) ?></div>
					<?php } ?>
				</TD>
				<TD>
					<?php foreach ($item['types'] as $typeKey) { ?>
						<span class="tag gray"><?= $e($types[$typeKey] ?? $typeKey) ?></span>
					<?php } ?>
				</TD>
				<TD class="text-center"><?= (int)$fieldCount[(int)$item['id']] ?></TD>
				<TD class="text-center">
					<a href="javascript:void(0)" onclick="profileAnketaOpen(<?= (int)$item['id'] ?>)" title="Поля анкеты" class="blue"><i class="icon-list-bullet"></i></a>
					&nbsp;
					<a href="javascript:void(0)" onclick="doLoad('/content/admin/<?= $e($thisfile) ?>?action=edit&id=<?= (int)$item['id'] ?>')" title="Редактировать анкету" class="gray"><i class="icon-pencil"></i></a>
					&nbsp;
					<a href="javascript:void(0)" title="Клонировать анкету" onclick="cloneProfileAnketa(<?= (int)$item['id'] ?>)" class="blue"><i class="icon-docs"></i></a>
					&nbsp;
					<a href="javascript:void(0)" onclick="deleteProfileAnketa(<?= (int)$item['id'] ?>)" title="Удалить анкету" class="red"><i class="icon-cancel-circled"></i></a>
				</TD>
			</TR>
		<?php } ?>
		</tbody>
	</TABLE>

	<div class="button--group1 box--child" style="position: fixed; bottom: 40px; left: 380px; z-index: 100;">
		<a href="javascript:void(0)" onclick="doLoad('/content/admin/<?= $e($thisfile) ?>?action=edit')" class="button bluebtn box-shadow"><i class="icon-plus-circled"></i> Добавить анкету</a>
	</div>

	<div class="space-100"></div>

	<script>
		function profileAnketaOpen(id) {

			$('#contentdiv').load('/content/admin/<?= $e($thisfile) ?>?action=list.item&ida=' + id);

		}

		function deleteProfileAnketa(id) {

			if (!confirm('Удалить анкету, её поля и все введённые значения?')) return;

			$.post('/content/admin/<?= $e($thisfile) ?>', {action: 'delete', id: id}, function () {

				$('#contentdiv').load('/content/admin/<?= $e($thisfile) ?>?action=list');

			}, 'json').fail(function (xhr) {
				alert((xhr.responseJSON && xhr.responseJSON.message) || 'Не удалось удалить анкету');
			});

		}

		function cloneProfileAnketa(id) {

			if (cloneProfileAnketa.busy) return;
			cloneProfileAnketa.busy = true;

			$.post('/content/admin/<?= $e($thisfile) ?>', {action: 'clone', id: id}, function (data) {

				if (data && data.result === 'ok' && data.id) {
					profileAnketaOpen(data.id);
				}
				else {
					alert((data && data.message) || 'Не удалось клонировать анкету');
				}

			}, 'json').fail(function (xhr) {
				alert((xhr.responseJSON && xhr.responseJSON.message) || 'Не удалось клонировать анкету');
			}).always(function () {
				cloneProfileAnketa.busy = false;
			});

		}
	</script>
	<?php
}
?>
