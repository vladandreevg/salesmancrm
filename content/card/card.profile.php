<?php
/* ============================ */
/*         SalesMan CRM         */
/* ============================ */
/* (C) 2016-2026 SalesMan       */
/*        www.isaler.ru         */
/* ============================ */

error_reporting(E_ERROR);
ini_set('display_errors', 1);
header('Pragma: no-cache');

$rootpath = dirname(__DIR__, 2);

include $rootpath."/inc/config.php";
include $rootpath."/inc/dbconnector.php";
include $rootpath."/inc/auth.php";
include $rootpath."/inc/func.php";
include $rootpath."/inc/settings.php";
include $rootpath."/inc/language/".$language.".php";

use Salesman\ProfileAnketa;

// Анонимный запрос: inc/auth.php без cookie сессии продолжает работу с iduser1 = 0,
// поэтому обработчик карточки отказывает сам.
if ((int)$iduser1 <= 0) {

	http_response_code(403);

	print 'Доступ запрещен';

	exit();

}

$clid   = (int)($_REQUEST['clid'] ?? 0);
$action = untag((string)($_REQUEST['action'] ?? ''));
$ida    = (int)($_REQUEST['ida'] ?? 0);

$profile = new ProfileAnketa();
$profile -> ensureSchema();

$e = static function ($value): string {
	return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$json = static function (array $data, int $status = 200): void {
	http_response_code($status);
	header('Content-Type: application/json; charset=utf-8');
	print json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	exit();
};

$type = $profile -> clientType($clid);

if ($action == 'save') {

	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
		$json(['result' => 'error', 'message' => 'Метод не поддерживается'], 405);
	}

	if (get_accesse($clid) != 'yes') {
		http_response_code(403);
		print 'Доступ запрещен';
		exit();
	}

	$values = $_POST['values'] ?? [];
	if (!is_array($values)) {
		$values = [];
	}

	try {

		$saved = $profile -> saveClient($clid, $ida, $values);
		$json(['result' => 'ok', 'message' => 'Анкета сохранена', 'saved' => $saved]);

	}
	catch (InvalidArgumentException $ex) {
		$json(['result' => 'error', 'message' => $ex -> getMessage()], 422);
	}

}

$canEdit = get_accesse($clid) == 'yes';

/**
 * Форма заполнения анкеты.
 */
if ($action == 'edit') {

	$item = $ida > 0 ? $profile -> getAnketa($ida) : null;

	if (!$item || $type === '' || !in_array($type, $item['types'], true)) {
		print '<div class="p10 gray">Анкета не найдена или недоступна для этого типа записи.</div>';
		exit();
	}

	$fields = $profile -> getFields($ida);

	?>
	<DIV class="zagolovok"><B>Анкета "<?= $e($item['title']) ?>"</B></DIV>

	<FORM action="/content/card/card.profile.php" method="post" name="profileAnketaForm" id="profileAnketaForm">
		<INPUT type="hidden" name="action" value="save">
		<INPUT type="hidden" name="clid" value="<?= $clid ?>">
		<INPUT type="hidden" name="ida" value="<?= $ida ?>">

		<?php if ((string)$item['content'] !== '') { ?>
			<div class="viewdiv"><?= nl2br($e($item['content'])) ?></div>
		<?php } ?>

		<DIV id="formtabs" class="box--child wp100 table--newface" style="max-height:80vh; overflow-y: auto; overflow-x: hidden">

			<?php if (!$fields) { ?>
				<DIV class="p10 gray">В анкете пока нет полей. Обратитесь к администратору.</DIV>
			<?php } ?>

			<?php foreach ($fields as $field) {

				$fid   = (int)$field['id'];
				$tip   = $field['tip'];
				$value = $profile -> fieldValue($clid, $fid);

				if ($tip === 'divider') { ?>
					<?= ProfileAnketa::fieldControl($field, $value) ?>
					<?php continue;
				} ?>

				<div class="flex-container box--child ablock bgwhite1 p10 wp97">

					<div class="flex-string wp100 mb5 gray2 fs-12 Bold"><?= $e($field['name']) ?>:</div>
					<div class="flex-string wp100 norelativ"><?= ProfileAnketa::fieldControl($field, $value) ?></div>

				</div>

			<?php } ?>

			<div class="space-30"></div>

		</DIV>

		<hr>

		<div class="button--pane pull-aright">

			<A href="javascript:void(0)" class="button profileAnketaSave">Сохранить</A>&nbsp;
			<A href="javascript:void(0)" class="button profileAnketaCancel">Отмена</A>

		</div>
	</FORM>

	<script>
		(function () {

			var form = $('#profileAnketaForm');
			var $dialog = $('#dialog');
			var $tabs = form.find('#formtabs');
			var hh = $('#dialog_container').actual('height') * 0.90;
			var hh2 = hh - $dialog.find('.zagolovok').actual('outerHeight') - $dialog.find('.button--pane').actual('outerHeight') - 30;

			if ($(window).width() > 990) $dialog.css('width', '800px');
			else $dialog.css('width', '90vw');

			$tabs.css('max-height', Math.max(120, hh2));

			form.find('textarea').each(function () {
				$(this).autoHeight(200);
			});

			$dialog.center();

			form.on('submit', function (event) {

				event.preventDefault();

				var button = form.find('.profileAnketaSave');
				if (button.data('busy')) return;
				button.data('busy', true).css('opacity', '.5');

				$.ajax({
					url: form.attr('action'),
					method: 'POST',
					data: form.serialize(),
					dataType: 'json'
				}).done(function (data) {

					if (data && data.result === 'ok') {

						window.profileAnketaCardSelected = <?= $ida ?>;
						DClose();
						settab('9');
						$('#message').fadeTo(1, 1).css('display', 'block').html(data.message || 'Анкета сохранена');
						setTimeout(function () { $('#message').fadeTo(1000, 0); }, 20000);

					}
					else {
						alert((data && data.message) || 'Не удалось сохранить анкету');
					}

				}).fail(function (xhr) {

					alert((xhr.responseJSON && xhr.responseJSON.message) || 'Не удалось сохранить анкету');

				}).always(function () {

					button.removeData('busy').css('opacity', '1');

				});

			});

			form.find('.profileAnketaSave').on('click', function () {
				form.trigger('submit');
			});

			form.find('.profileAnketaCancel').on('click', function () {
				DClose();
			});

		})();
	</script>
	<?php
	exit();

}

if ($action != '') {
	http_response_code(404);
	print '<div class="p10 gray">Неизвестное действие</div>';
	exit();
}

$available = $profile -> anketasForClient($clid);
$filled    = $profile -> filledAnketas($clid);
$filledIds = array_map('intval', array_column($filled, 'id'));

$unfilled = array_values(array_filter($available, static function ($item) use ($filledIds) {
	return !in_array((int)$item['id'], $filledIds, true);
}));

?>
<DIV id="profile" class="p5">

	<?php if (!$available) { ?>

		<DIV class="gray p10">Для этого типа записи анкеты профиля не настроены.</DIV>

	<?php } else { ?>

		<DIV id="profileAnketaMore" class="ftabs" data-id="container">

			<?php if ($canEdit && $unfilled) { ?>

				<DIV class="batton-edit pt10 pb15 zindex-10">

					<DIV class="relativ">

						<A href="javascript:void(0)" title="Добавить анкету" class="tagsmenuToggler"><i class="icon-angle-down broun" id="mapii"></i> Добавить анкету&nbsp;<i class="icon-plus-circled-1 blue"></i></A>

						<DIV class="tagsmenu toright hidden w2002">

							<DIV class="items noBold fs-09">

								<?php foreach ($unfilled as $item) {
									$fid = (int)$item['id']; ?>

									<DIV class="item ha hand w200 profileAnketaAdd" data-id="<?= $fid ?>">
										<i class="icon-doc-inv-alt blue"></i>&nbsp;<?= $e($item['title']) ?>
									</DIV>

								<?php } ?>

							</DIV>

						</DIV>

					</DIV>

				</DIV>

			<?php } ?>

			<?php if ($filled) { ?>

				<div id="ytabs">

					<ul class="gray flex-container blue">

						<?php foreach ($filled as $item) { $fid = (int)$item['id']; ?>

							<li class="flex-string" data-link="profileAnketa<?= $fid ?>" data-id="<?= $fid ?>"><?= $e($item['title']) ?></li>

						<?php } ?>

					</ul>

				</div>

				<div id="profileAnketaContainer" class="fcontainer1 pt10">

					<?php foreach ($filled as $item) {

						$fid    = (int)$item['id'];
						$fields = $profile -> getFields($fid);

						?>

						<div class="profileAnketa<?= $fid ?> cbox">

							<DIV class="relativ" data-ida="<?= $fid ?>">

								<?php if ($canEdit) { ?>
									<DIV class="block1 mt10 mb20 text-right">
										<A href="javascript:void(0)" onclick="doLoad('/content/card/card.profile.php?action=edit&clid=<?= $clid ?>&ida=<?= $fid ?>')" class="blue"><i class="icon-pencil"></i> Редактировать</A>
									</DIV>
								<?php } ?>

								<?php if ((string)$item['content'] !== '') { ?>
									<DIV class="gray smalltxt mt5"><?= nl2br($e($item['content'])) ?></DIV>
								<?php } ?>

								<!--<HR class="hr--10">-->

								<DIV class="flex-container wp100">

									<?php foreach ($fields as $field) {

										$value = $profile -> fieldValue($clid, (int)$field['id']);
										$tip   = $field['tip'];

										if ($tip === 'divider') { ?>
											<?= ProfileAnketa::fieldControl($field, $value) ?>
											<?php continue;
										}

										if ($field['pwidth'] <= 25) $width = 'wp25';
										elseif ($field['pwidth'] <= 50) $width = 'wp50';
										else $width = 'wp100';

										?>
										<DIV class="flex-string <?= $width ?> mb15">
											<DIV class="fname pb3 fs-10"><?= $e($field['name']) ?>:</DIV>
											<DIV class="text-content relativ">
												<?php if ($value === '') { ?>
													<DIV class="tags gray">--не заполнен--</DIV>
												<?php } elseif ($tip === 'checkbox') { ?>
													<?php foreach (array_filter(explode(';', $value), 'strlen') as $variant) { ?>
														<DIV class="tagsfull white"><?= $e($variant) ?></DIV>
													<?php } ?>
												<?php } elseif ($tip === 'text') { ?>
													<?= nl2br($e($value)) ?>
												<?php } else { ?>
													<DIV class="tagsfull white"><?= $e($value) ?></DIV>
												<?php } ?>
											</DIV>
										</DIV>

									<?php } ?>

								</DIV>

							</DIV>

						</div>

					<?php } ?>

				</div>

			<?php } else { ?>

				<DIV class="fcontainer gray p10">Заполненных анкет пока нет.</DIV>

			<?php } ?>

		</DIV>

	<?php } ?>

</DIV>

<script>
	(function () {

		var $wrap = $('#profileAnketaMore');

		if (!$wrap.length) return;

		$wrap.find('#ytabs li').removeClass('active');
		$wrap.find('.cbox').addClass('hidden');

		var selected = parseInt(window.profileAnketaCardSelected, 10) || 0;
		window.profileAnketaCardSelected = 0;

		var $initial = $wrap.find('#ytabs li').first();

		if (selected > 0) {
			var $selected = $wrap.find('#ytabs li[data-link="profileAnketa' + selected + '"]');
			if ($selected.length) $initial = $selected;
		}

		$initial.addClass('active').closest('.ftabs').find('.' + $initial.data('link')).removeClass('hidden');

		$wrap.find('.profileAnketaAdd').off('click').on('click', function () {

			var id = parseInt($(this).data('id'), 10) || 0;

			if (!id) return;

			doLoad('/content/card/card.profile.php?action=edit&clid=<?= $clid ?>&ida=' + id);

		});

	})();
</script>
