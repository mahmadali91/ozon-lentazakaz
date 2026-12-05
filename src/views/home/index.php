<?php
$trial = (int) config('app.trial_days', 7);
$shot = static fn(string $name, string $alt, string $cls = '') => '<figure class="shot ' . $cls . '"><div class="mock-bar"><i></i><i></i><i></i></div>'
    . '<img src="/assets/img/screens/' . $name . '.webp" alt="' . e($alt) . '" loading="lazy" decoding="async"></figure>';
?>
<section class="hero">
  <div class="container">
    <span class="badge badge-accent"><?= icon('zap', 14) ?> Данные из официального Seller API Ozon</span>
    <h1 style="margin-top:18px">Все заказы <span>Ozon</span> и чистая прибыль в одном окне</h1>
    <p class="lead">Живая лента заказов по всем схемам — FBS, FBO, rFBS, FBP и кроссбордер. Отправления и доставки считаются так же, как в кабинете Ozon, а прибыль — по начислениям и отчёту о реализации Ozon. Уведомления в MAX и Telegram и несколько магазинов в одном окне.</p>
    <div class="row">
      <a class="btn btn-lg" href="/register">Начать бесплатно</a>
      <a class="btn btn-lg btn-ghost" href="#screens">Посмотреть сервис</a>
    </div>
    <div class="hero-note"><?= $trial ?> дней полного доступа бесплатно · без привязки карты</div>
    <div class="hero-shot"><?= $shot('feed-list', 'Лента заказов Ozon: отправления, доставки и прибыль') ?></div>
  </div>
</section>

<section class="stats-strip">
  <div class="container">
    <div><b>5 мин</b><span>новый заказ в ленте</span></div>
    <div><b>5 схем</b><span>FBS, FBO, rFBS, FBP, кроссбордер</span></div>
    <div><b>1 в 1</b><span>заказы и доставки как в кабинете Ozon</span></div>
    <div><b>₽</b><span>суммы в валюте магазина, пересчёт по курсу ЦБ</span></div>
  </div>
</section>

<section class="section" id="screens">
  <div class="container">
    <h2>Как выглядит сервис</h2>
    <p class="sub">Реальные экраны сервиса на демонстрационных данных.</p>

    <div class="showcase">
      <div class="showcase-text">
        <span class="badge badge-accent">Лента заказов</span>
        <h3>Лентой или плиткой — как удобнее</h3>
        <p>Каждое отправление с крупным фото товара, схемой, складом, городом и ценой продавца. Переключайте вид одной кнопкой: подробная лента или плитка с карточками товаров.</p>
        <ul class="ticks">
          <li>Фильтры: сегодня, вчера, 7 и 30 дней, свой период, схема, магазин, поиск по номеру отправления, SKU и артикулу</li>
          <li>Заказы — без отменённых, «Доставлено» — по дате доставки за вычетом возвратов, как в кабинете Ozon</li>
          <li><b>Прибыль по доставленным</b> прямо в шапке ленты, рядом — средний чек и оценка по каждому SKU</li>
        </ul>
      </div>
      <?= $shot('feed-tiles', 'Лента заказов Ozon в виде плитки') ?>
    </div>

    <div class="showcase rev">
      <div class="showcase-text">
        <span class="badge badge-accent">Финансы</span>
        <h3>Чистая прибыль по начислениям и отчёту о реализации</h3>
        <p>Начисления Ozon по дням, отчёт о реализации за месяц и реклама через Performance API загружаются сами. Сервис считает выручку, комиссию, логистику, услуги, налог, себестоимость и показывает, сколько вы реально заработали.</p>
        <ul class="ticks">
          <li>Сводка, ОПИУ по неделям и месяцам, прибыль по каждому SKU, ABC-анализ</li>
          <li>Начисления по статьям, детализация по отправлению, реклама, прочие расходы</li>
          <li>Цены под целевую маржу: комиссия Ozon, логистика и налог считаются для FBO и FBS</li>
        </ul>
      </div>
      <?= $shot('finance', 'Финансы: сводка чистой прибыли') ?>
    </div>

    <div class="showcase">
      <div class="showcase-text">
        <span class="badge badge-accent">ОПИУ</span>
        <h3>Отчёт о прибылях и убытках без Excel</h3>
        <p>Те же строки, что в привычной таблице: реализация, возвраты, к оплате, удержания Ozon, себестоимость, налог, реклама — по неделям или месяцам, с маржой и ROI.</p>
      </div>
      <?= $shot('opiu', 'ОПИУ по неделям') ?>
    </div>

    <div class="showcase rev">
      <div class="showcase-text">
        <span class="badge badge-accent">Товары</span>
        <h3>Прибыль и себестоимость каждого SKU</h3>
        <p>Укажите себестоимость, налог и прочие расходы — сервис посчитает юнит-экономику по тарифам Ozon для каждой схемы и покажет прибыль в каждом отправлении.</p>
      </div>
      <?= $shot('products', 'Товары и прибыль') ?>
    </div>

    <div class="showcase phones">
      <div class="showcase-text">
        <span class="badge badge-accent">Телефон и Telegram</span>
        <h3>Заказы всегда под рукой</h3>
        <p>Сайт удобно работает с телефона: лента, расчёт прибыли по отправлению, фильтры. А бот <a href="https://t.me/<?= e((string) config('telegram.bot_username', 'OzonLinkoz_bot')) ?>" target="_blank" rel="noopener">@<?= e((string) config('telegram.bot_username', 'OzonLinkoz_bot')) ?></a> пришлёт сообщение о каждом новом заказе, доставке, отмене или возврате — даже когда сайт закрыт.</p>
      </div>
      <div class="phone-pair">
        <figure class="phone"><img src="/assets/img/screens/mobile-feed.webp" alt="Лента заказов на телефоне" loading="lazy" decoding="async"></figure>
        <figure class="phone"><img src="/assets/img/screens/mobile-order.webp" alt="Расчёт прибыли по заказу на телефоне" loading="lazy" decoding="async"></figure>
      </div>
    </div>
  </div>
</section>

<section class="section" id="features" style="background:var(--surface);border-top:1px solid var(--border);border-bottom:1px solid var(--border)">
  <div class="container">
    <h2>Всё, что нужно продавцу Ozon</h2>
    <p class="sub">Не нужно держать открытым кабинет продавца и обновлять страницу: заказы и деньги считаются сами.</p>
    <div class="grid grid-features">
      <div class="card feature"><div class="ico"><?= icon('zap') ?></div><h3>Реальное время</h3><p>Официальный метод Ozon «Список отправлений»: новые заказы, смена статусов, отмены и возвраты появляются в течение 5 минут.</p></div>
      <div class="card feature"><div class="ico"><?= icon('check') ?></div><h3>Цифры как в кабинете Ozon</h3><p>Заказы — по отправлениям Ozon без отменённых, «Доставлено» — по дате доставки минус возвраты. Количество совпадает с кабинетом.</p></div>
      <div class="card feature"><div class="ico"><?= icon('box') ?></div><h3>Все схемы работы</h3><p>FBS, FBO, rFBS, FBP и кроссбордер. Схема определяется автоматически по каждому отправлению.</p></div>
      <div class="card feature"><div class="ico"><?= icon('chart') ?></div><h3>Чистая прибыль</h3><p>Юнит-экономика по тарифам Ozon в ленте и точный расчёт по начислениям и отчёту о реализации: ОПИУ, товары, ABC-анализ.</p></div>
      <div class="card feature"><div class="ico"><?= icon('send') ?></div><h3>Уведомления в MAX и Telegram</h3><p>Новый заказ — сразу сообщение с товаром, ценой, складом и городом. Можно включить доставки, отмены и возвраты.</p></div>
      <div class="card feature"><div class="ico"><?= icon('store') ?></div><h3>Магазины</h3><p>Подключите несколько кабинетов Ozon — каждый со своими ключами, налогом и расходами. Суммы показываются в валюте магазина.</p></div>
      <div class="card feature"><div class="ico"><?= icon('users') ?></div><h3>Команда</h3><p>Добавьте менеджеров с отдельным входом: они видят ленту, но не тариф и оплату.</p></div>
      <div class="card feature"><div class="ico"><?= icon('download') ?></div><h3>Выгрузка в Excel</h3><p>Заказы за любой период, прибыль по товарам и детализация финансов — в файл для Excel в один клик.</p></div>
      <div class="card feature"><div class="ico"><?= icon('lock') ?></div><h3>Безопасно</h3><p>Client-Id и Api-Key хранятся в зашифрованном виде (AES-256) и работают только на чтение. Удалить ключи можно в один клик.</p></div>
    </div>
    <div style="margin-top:36px" class="schemes">
      <span class="badge badge-scheme">FBO · склад Ozon</span>
      <span class="badge badge-scheme">FBS · склад продавца</span>
      <span class="badge badge-scheme">rFBS · доставка продавца</span>
      <span class="badge badge-scheme">FBP · склад партнёра</span>
      <span class="badge badge-scheme">Кроссбордер</span>
      <span class="badge badge-scheme">Эконом-схемы FBO и FBS</span>
    </div>
  </div>
</section>

<section class="section" id="how">
  <div class="container">
    <h2>Подключение за 3 минуты</h2>
    <p class="sub">Никаких программ и настроек: нужны только Client-Id и Api-Key из кабинета продавца.</p>
    <div class="grid grid-3 steps">
      <div class="step"><h3>Зарегистрируйтесь</h3><p class="muted">Логин, телефон и пароль — пробный период на <?= $trial ?> дней включится автоматически.</p></div>
      <div class="step"><h3>Создайте ключи Seller API</h3><p class="muted">Кабинет Ozon → Настройки → Seller API → «Создать ключ». Отметьте роли «Заказы FBS/FBO», «Товары», «Цены и остатки» и «Финансы» — права администратора не нужны. Скопируйте Client-Id и Api-Key.</p></div>
      <div class="step"><h3>Смотрите ленту и прибыль</h3><p class="muted">Вставьте Client-Id и Api-Key — отправления появятся через несколько минут, начисления и отчёт о реализации загрузятся сами, а уведомления придут в MAX или Telegram.</p></div>
    </div>
  </div>
</section>

<section class="section" id="pricing" style="padding-top:0">
  <div class="container">
    <h2>Тарифы</h2>
    <p class="sub">Начните с бесплатного пробного периода. Скидка до 20% при оплате за несколько месяцев.</p>
    <div class="plans">
      <?php foreach ($plans as $code => $p): ?>
        <div class="card plan <?= !empty($p['popular']) ? 'popular' : '' ?>">
          <?php if (!empty($p['popular'])): ?><span class="badge badge-accent tag">Популярный</span><?php endif; ?>
          <div class="plan-name"><?= e($p['name']) ?></div>
          <?php if (!empty($p['tagline'])): ?><div class="plan-tagline"><?= e($p['tagline']) ?></div><?php endif; ?>
          <div class="plan-price"><?= $p['price'] > 0 ? number_format($p['price'], 0, ',', ' ') . ' ₽' : '0 ₽' ?> <small>/ мес</small></div>
          <ul>
            <?php foreach ($p['features'] as $feat): ?><li><?= e($feat) ?></li><?php endforeach; ?>
          </ul>
          <a class="btn <?= !empty($p['popular']) ? '' : 'btn-ghost' ?> btn-block" href="/register"><?= $p['price'] > 0 ? 'Попробовать' : 'Начать' ?></a>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="muted small" style="text-align:center;margin-top:18px">Можно вернуть оставшуюся сумму в течение 15 дней с даты оплаты — см. <a href="/oferta">оферту</a>.</p>
  </div>
</section>

<section class="section" id="faq">
  <div class="container" style="max-width:820px">
    <h2>Частые вопросы</h2>
    <div class="faq" style="margin-top:28px">
      <details><summary>Откуда берутся данные?</summary><p>Только из официального Seller API Ozon по вашим ключам: отправления FBS и FBO (реальное время), товары, цены и остатки, начисления Ozon по дням, отчёт о реализации за месяц и расходы рекламы через Performance API.</p></details>
      <details><summary>Совпадают ли цифры с кабинетом Ozon?</summary><p>Количество заказов и доставок совпадает: заказы считаются по отправлениям без отменённых, «Доставлено» — по дате доставки за вычетом возвратов. Суммы могут отличаться на 1–3%: Ozon округляет комиссии и логистику по своим тарифам. Точные деньги — в разделе «Финансы» по начислениям и отчёту о реализации.</p></details>
      <details><summary>Почему прибыль в ленте указана «по доставленным»?</summary><p>Деньги приходят только за доставленные товары, поэтому главная цифра — прибыль по доставленным за период. В ленте это оценка по тарифам Ozon, точный расчёт — в «Финансах» по начислениям Ozon.</p></details>
      <details><summary>Работает ли с кабинетами не в рублях?</summary><p>Да. Сервис определяет валюту каждого кабинета и показывает суммы в ней, а по кнопке пересчитывает всё в рубли по курсу ЦБ РФ. Суммы в разных валютах считаются отдельно, без смешивания.</p></details>
      <details><summary>Это безопасно? Сервис может что-то изменить в кабинете?</summary><p>Создайте ключ с ролями только на чтение, без прав администратора, — тогда через него невозможно ничего изменить. Client-Id и Api-Key хранятся в зашифрованном виде, их можно удалить в любой момент.</p></details>
      <details><summary>Какие роли ключа выбрать?</summary><p>«Заказы FBS/FBO», «Товары», «Цены и остатки» и «Финансы». Для расходов рекламы дополнительно подключается Performance API в карточке магазина. Права администратора не нужны: они дают лишний доступ.</p></details>
      <details><summary>Как оплатить?</summary><p>Банковской картой или СБП через ЮKassa прямо в личном кабинете. Тариф включается сразу после оплаты.</p></details>
    </div>
  </div>
</section>

<section class="section" style="padding-top:0">
  <div class="container" style="text-align:center">
    <div class="card" style="padding:40px 20px;background:linear-gradient(135deg,var(--accent),var(--accent-2));color:#fff;border:0">
      <h2 style="color:#fff">Попробуйте бесплатно <?= $trial ?> дней</h2>
      <p style="opacity:.9;margin-bottom:22px">Подключите магазин за 3 минуты и посмотрите на свои заказы Ozon и прибыль по-новому.</p>
      <a class="btn btn-lg" style="background:#fff;color:#005bff" href="/register">Создать аккаунт</a>
      <?php if (support_telegram() !== ''): ?><p style="margin:18px 0 0;opacity:.9">Новости и поддержка — в Telegram-канале <a href="https://t.me/<?= e(support_telegram()) ?>" target="_blank" rel="noopener" style="color:#fff;font-weight:700">@<?= e(support_telegram()) ?></a></p><?php endif; ?>
    </div>
  </div>
</section>
