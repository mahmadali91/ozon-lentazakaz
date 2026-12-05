<?php
use App\Core\View;
use App\Services\StoreService;

$scopeLabels = StoreService::SCOPE_LABELS;
$slots = max(0, (int) $plan['stores'] - count($stores));
$old = static fn(string $k, string $d = '') => e(old($k, $d));
?>
<div class="topbar">
  <h1>Магазины Ozon</h1>
  <span class="muted small"><?= count($stores) ?> из <?= (int) $plan['stores'] ?> по тарифу «<?= e($plan['name']) ?>»</span>
  <?php if (!empty($plan['store_price']) && $plan['expires_at']): ?><a class="btn btn-sm btn-ghost" href="/app/billing#add-store">+ Магазин к тарифу</a><?php endif; ?>
</div>

<?php if ($slots > 0): ?>
<div class="card">
  <div class="card-title"><?= icon('plus', 18) ?> Подключить магазин</div>
  <p class="small muted">Где взять ключи: кабинет Ozon → <b>Настройки → Seller API</b>. Создайте ключ с ролями
    «Заказы FBS/FBO», «Товары», «Цены и остатки», «Финансы» (или Admin). Client-Id — число рядом со списком ключей.
    Ключ показывается один раз — скопируйте его сразу.</p>
  <form method="post" action="/app/stores" class="grid-form">
    <?= csrf_field() ?>
    <label>Client-Id <input type="text" name="client_id" inputmode="numeric" placeholder="123456" required></label>
    <label>Api-Key <input type="password" name="api_key" placeholder="ключ из кабинета Ozon" required autocomplete="off"></label>
    <label>Название магазина <input type="text" name="name" placeholder="необязательно, возьмём название компании" maxlength="120"></label>
    <label>Налог, % <input type="text" inputmode="decimal" name="tax_rate" value="6"></label>
    <label>НДС, % <input type="text" inputmode="decimal" name="vat_rate" value="0"></label>
    <label>Расходы в неделю, ₽ <input type="text" inputmode="decimal" name="weekly_expense" placeholder="0"></label>
    <button class="btn">Подключить</button>
  </form>
</div>
<?php endif; ?>

<?php if (!$stores): ?>
  <div class="card empty"><div class="ico"><?= icon('store', 30) ?></div><h3>Магазинов пока нет</h3>
    <p>Подключите кабинет Ozon, чтобы видеть заказы, товары и финансы.</p></div>
<?php endif; ?>

<?php foreach ($stores as $s): $id = (int) $s['id']; $scopes = StoreService::scopes($s); $roles = StoreService::keyRoles($s); ?>
  <div class="card store-card" id="store-<?= $id ?>">
    <div class="store-head">
      <div style="min-width:0">
        <div class="row" style="gap:8px;align-items:center;flex-wrap:wrap">
          <h3 style="margin:0"><?= e($s['name']) ?></h3>
          <?php if ((int) $s['is_premium']): ?><span class="badge badge-accent">Premium</span><?php endif; ?>
          <?php if (!(int) $s['is_active']): ?><span class="badge">на паузе</span><?php endif; ?>
        </div>
        <div class="muted small">
          <?= e((string) $s['company_name']) ?><?= $s['company_inn'] ? ' · ИНН ' . e((string) $s['company_inn']) : '' ?>
          · Client-Id <?= e((string) $s['client_id']) ?> · ключ <?= e((string) $s['key_hint']) ?>
          <?= $s['key_expires_at'] ? ' · действует до ' . date_ru((string) $s['key_expires_at'], false) : '' ?>
          · <?= (int) ($counts[$id] ?? 0) ?> отправлений
        </div>
      </div>
      <div class="row" style="gap:6px;flex-wrap:wrap">
        <form method="post" action="/app/stores/<?= $id ?>/toggle"><?= csrf_field() ?>
          <button class="btn btn-sm btn-ghost"><?= (int) $s['is_active'] ? 'Пауза' : 'Включить' ?></button></form>
        <form method="post" action="/app/stores/<?= $id ?>/resync" data-confirm="Перезагрузить все данные магазина из Ozon?"><?= csrf_field() ?>
          <button class="btn btn-sm btn-ghost"><?= icon('refresh', 14) ?> Перезагрузить</button></form>
        <form method="post" action="/app/stores/<?= $id ?>/delete" data-confirm="Удалить магазин и все его данные? Ключи будут стёрты."><?= csrf_field() ?>
          <button class="btn btn-sm btn-ghost">Удалить</button></form>
      </div>
    </div>

    <?php if ($s['last_error']): ?>
      <div class="alert alert-error small"><?= e((string) $s['last_error']) ?> <span class="muted">(<?= date_ru((string) $s['last_error_at']) ?>)</span></div>
    <?php endif; ?>

    <div class="store-grid">
      <div>
        <h4>Доступ ключа</h4>
        <div class="kv-list">
          <?php foreach ($scopeLabels as $k => $label): $ok = $scopes[$k] ?? true; ?>
            <div class="kv"><span><?= e($label) ?></span><b class="<?= $ok ? 'pos' : 'neg' ?>"><?= $ok ? '✓' : '✗' ?></b></div>
          <?php endforeach; ?>
          <?php if ($roles): ?>
            <div class="kv"><span>Роли ключа</span><b class="small"><?= e(implode(', ', array_column($roles, 'name'))) ?></b></div>
          <?php endif; ?>
        </div>
        <details class="small">
          <summary class="muted">Заменить ключи</summary>
          <form method="post" action="/app/stores/<?= $id ?>/token" class="grid-form" style="margin-top:8px">
            <?= csrf_field() ?>
            <label>Client-Id <input type="text" name="client_id" value="<?= e((string) $s['client_id']) ?>" required></label>
            <label>Новый Api-Key <input type="password" name="api_key" required autocomplete="off"></label>
            <button class="btn btn-sm">Проверить и сохранить</button>
          </form>
        </details>
      </div>

      <div>
        <h4>Налог и расходы</h4>
        <form method="post" action="/app/stores/<?= $id ?>/finance" class="grid-form">
          <?= csrf_field() ?>
          <label>Налог, %<input type="text" inputmode="decimal" name="tax_rate" value="<?= $s['tax_rate'] !== null ? e((string) (float) $s['tax_rate']) : '6' ?>"></label>
          <label>НДС, %<input type="text" inputmode="decimal" name="vat_rate" value="<?= $s['vat_rate'] !== null ? e((string) (float) $s['vat_rate']) : '0' ?>"></label>
          <label>Расходы в неделю, ₽<input type="text" inputmode="decimal" name="weekly_expense" value="<?= $s['weekly_expense'] !== null ? e((string) (float) $s['weekly_expense']) : '' ?>"></label>
          <button class="btn btn-sm">Сохранить</button>
        </form>
        <form method="post" action="/app/stores/<?= $id ?>/rename" class="row" style="gap:6px;margin-top:10px">
          <?= csrf_field() ?><input type="text" name="name" value="<?= e((string) $s['name']) ?>" maxlength="120" aria-label="Название">
          <button class="btn btn-sm btn-ghost">Переименовать</button>
        </form>
      </div>

      <div>
        <h4>Реклама (Performance API)</h4>
        <?php if (!empty($adsEnabled[$id])): ?>
          <p class="small muted">Ключи подключены<?= $s['ads_ok_at'] ? ', данные обновлялись ' . date_ru((string) $s['ads_ok_at']) : '' ?>.
            Расходы по SKU — в <a href="/app/finance/ads">«Финансы → Реклама»</a>.</p>
          <form method="post" action="/app/stores/<?= $id ?>/ads/delete" data-confirm="Отключить рекламу и удалить её данные?"><?= csrf_field() ?>
            <button class="btn btn-sm btn-ghost">Отключить</button></form>
        <?php else: ?>
          <form method="post" action="/app/stores/<?= $id ?>/ads" class="grid-form">
            <?= csrf_field() ?>
            <label>client_id <input type="text" name="perf_client_id" placeholder="…@advertising.performance.ozon.ru" autocomplete="off"></label>
            <label>client_secret <input type="password" name="perf_secret" placeholder="секрет" autocomplete="off"></label>
            <button class="btn btn-sm">Подключить</button>
          </form>
          <p class="small muted">Вкладка Performance API в кабинете Ozon → Настройки → API-ключи. Необязательно.</p>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($canClients): ?>
      <div class="store-clients">
        <h4>Доступ клиентам</h4>
        <?php $list = array_filter($clients, static fn($c) => (int) $c['store_id'] === $id); ?>
        <?php if ($list): ?>
          <div class="kv-list">
            <?php foreach ($list as $c): ?>
              <div class="kv"><span><?= e((string) $c['email']) ?> <?= !empty($c['confirmed_at']) ? '<span class="muted small">подтверждён</span>' : '<span class="muted small">ждёт подтверждения</span>' ?></span>
                <form method="post" action="/app/stores/<?= $id ?>/clients/<?= (int) $c['user_id'] ?>/delete" data-confirm="Закрыть доступ?"><?= csrf_field() ?>
                  <button class="icon-btn" title="Закрыть доступ" aria-label="Закрыть доступ">×</button></form></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <form method="post" action="/app/stores/<?= $id ?>/clients" class="row" style="gap:6px;margin-top:8px">
          <?= csrf_field() ?><input type="email" name="email" placeholder="email клиента" required>
          <button class="btn btn-sm">Открыть доступ</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>

<div class="card small muted">
  <b>Не попадают заказы?</b> Проверьте: 1) у ключа есть роль «Заказы» (FBS/FBO); 2) cron запущен —
  <a href="/admin">админ-панель</a> → «Состояние cron»; 3) в карточке магазина нет ошибки синхронизации.
  Первая загрузка отправлений за 31 день занимает несколько минут.
</div>
